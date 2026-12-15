"""Offline evidence checks only. No live access, archive writes or authorizations."""
import gzip
import hashlib
import json
import re
import sqlite3
import sys
from pathlib import Path

from native_snapshot import capture, compare_values, verify_native

LEVELS = ("raw", "hour", "day", "week", "month", "year")
STAGES = ("before", "changed", "rebuilt", "retained")


def require(ok, message):
    if not ok:
        raise ValueError(message)


def unique(pairs):
    result = dict(pairs)
    require(len(result) == len(pairs), "duplicate key")
    return result


def decode(data):
    return json.loads(data, object_pairs_hook=unique)


def encode(value):
    return json.dumps(value, allow_nan=False, sort_keys=True, separators=(",", ":")).encode()


def digest(data):
    return hashlib.sha256(data).hexdigest()


def inspect(folder, native_root=None):
    """Reconstruct each stream in a private, disposable SQLite database and reread it."""
    folder = Path(folder)
    m = decode((folder / "manifest.json").read_bytes())
    meta = m["before"]
    for number in (m["archive"], meta["VariableID"], m["verified"], m["end"]):
        require(type(number) is int and number > 0, "identity or time")
    require(type(meta["RecordCount"]) is int and meta["RecordCount"] >= 0 and
            type(meta["AggregationActive"]) is bool and type(meta["IsValid"]) is bool and
            type(meta["AggregationType"]) is int and type(meta["CounterIgnoreZeros"]) is bool and
            isinstance(meta["Compaction"], list), "metadata")
    require(m["verified"] >= m["end"] and set(m["levels"]) == set(LEVELS), "incomplete manifest")
    result = {"archive": m["archive"], "end": m["end"], "path": m["path"],
              "metadata": {k: meta[k] for k in ("VariableID", "AggregationActive",
                           "AggregationType", "CounterIgnoreZeros", "Compaction", "IsValid")}}
    database = sqlite3.connect("")
    try:
        database.execute("create table points (seq integer primary key, payload blob)")
        for level in LEVELS:
            entry = m["levels"][level]
            require(entry["parts"], "missing block " + level)
            database.execute("delete from points")
            source = hashlib.sha256()
            count = 0
            first = last = None
            for name, expected in entry["parts"].items():
                require(re.fullmatch(level + r"-[0-9]+\.json\.gz", name), "block name")
                with gzip.open(folder / name, "rb") as stream:
                    data = stream.read(16777217)
                require(len(data) <= 16777216 and digest(data) == expected, "block integrity " + name)
                rows = decode(data)
                require(isinstance(rows, list) and len(rows) <= 10000, "invalid block")
                for row in rows:
                    t = row["TimeStamp"]
                    require(type(t) is int and 0 < t <= m["end"] and
                            (first is None or t <= first), "timestamp order " + name)
                    if count == 0:
                        last = t
                    first = t
                    count += 1
                    if level == "raw":
                        require("Value" in row, "missing value")
                        row.pop("Duration", None)  # query-relative; original retained in block
                    else:
                        require({"Min", "Max", "Avg", "MinTime", "MaxTime", "Duration"} <= row.keys(),
                                "missing aggregate fields")
                    payload = encode(row) + b"\n"
                    source.update(payload)
                    database.execute("insert into points values (?, ?)", (count, payload))
            require((count, first, last) == (entry["count"], entry["first"], entry["last"]),
                    "bounds " + level)
            if level == "raw":
                require((count, first or 0, last or 0) ==
                        (meta["RecordCount"], meta["FirstTime"], meta["LastTime"]), "raw coverage")
            restored = hashlib.sha256()
            for payload, in database.execute("select payload from points order by seq"):
                restored.update(payload)
            require(source.digest() == restored.digest(), "restore mismatch")
            if native_root is not None:
                rows = (decode(b) for b, in database.execute("select payload from points order by seq desc"))
                compare_values(native_root, meta["VariableID"], level, rows)
            result[level] = [count, first, last, restored.hexdigest()]
    finally:
        database.close()
    return result


def verify(plan, stage):
    require(stage in STAGES and plan["series"] and type(plan["series"]) is list, "scope")
    policy = Path(plan["policy"]).read_bytes()
    require(digest(policy) == plan["policyHash"], "policy changed")
    holds = decode(policy)
    require(isinstance(holds, dict), "invalid policy")
    seen = set()
    for item in plan["series"]:
        identity = (item["archive"], item["id"])
        require(all(type(i) is int and i > 0 for i in identity), "invalid target")
        register = holds[str(identity[0])]
        require(isinstance(register, dict) and str(identity[1]) not in register, "protected series")
        require(identity not in seen and item["status"] == "reviewed" and
                all(isinstance(item[k], str) and item[k].strip() for k in
                    ("decision", "recoveryTest", "independentStorage", "cutover")), "hold or missing proof")
        seen.add(identity)
        baseline = None
        paths = []
        verified = 0
        for phase in STAGES[:STAGES.index(stage)+1]:
            proof = item[phase]
            path = Path(proof["capture"])
            manifest = path / "manifest.json"
            require(all(not manifest.samefile(p) for p in paths), "reused phase")
            paths.append(manifest)
            observed = inspect(path)
            stamp = decode(manifest.read_bytes())["verified"]
            require(stamp > verified, "stale capture")
            verified = stamp
            require((observed["archive"], observed["metadata"]["VariableID"]) == identity,
                    "wrong series")
            if phase == "before":
                baseline = observed
                verify_native(proof, baseline)
                require(inspect(path, Path(proof["native"]) / "db") == baseline, "API drift")
                for role in ("copy", "reread"):
                    other = Path(proof[role])
                    other_manifest = other / "manifest.json"
                    require(all(not other_manifest.samefile(p) for p in paths), "duplicate evidence")
                    paths.append(other_manifest)
                    require(inspect(other) == baseline, role + " differs")
                    if role == "reread":
                        timestamp = decode(other_manifest.read_bytes())["verified"]
                        require(timestamp >= verified, "stale baseline reread")
                        verified = timestamp
                    else:
                        for level in decode(manifest.read_bytes())["levels"].values():
                            for name in level["parts"]:
                                require(not (path / name).samefile(other / name) and
                                        (path / name).read_bytes() == (other / name).read_bytes(),
                                        "copy block differs")
                require((Path(proof["copy"]) / "manifest.json").read_bytes() == manifest.read_bytes(),
                        "copy manifest differs")
                require(digest(encode(baseline)) == proof["sha256"], "baseline changed")
            else:
                require(proof["reason"].strip() and set(proof["expected"]) <= baseline.keys(),
                        "missing phase rationale or unknown field")
                expected = {**baseline, **proof["expected"]}
                for key in expected:
                    require(observed[key] == expected[key], f"{identity} {phase} differs: {key}")
                if phase in ("rebuilt", "retained"):
                    require(observed["metadata"]["IsValid"] is True, "invalid aggregates")
                baseline = observed
    return {"verifiedThrough": stage, "series": len(seen), "authorizesWrite": False}


if __name__ == "__main__":
    try:
        if len(sys.argv) == 6 and sys.argv[1] == "capture-native":
            _, _, version, source, api, destination = sys.argv
            print(capture(source, destination, inspect(api, source), version))
        elif len(sys.argv) == 3 and sys.argv[1] == "inspect":
            report = inspect(sys.argv[2])
            print(json.dumps({"summary": report, "sha256": digest(encode(report))}))
        else:
            _, stage, file, pin = sys.argv
            content = Path(file).read_bytes()
            require(digest(content) == pin, "plan changed")
            print(json.dumps(verify(decode(content), stage)))
    except Exception as error:
        sys.exit("STOP: " + str(error))
