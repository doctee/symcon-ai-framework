"""Offline byte preservation of a frozen Symcon 10.0 numeric CSV series."""
from datetime import datetime, timezone
import hashlib
import json
import re
from pathlib import Path


def check(ok, reason):
    if not ok:
        raise ValueError("native snapshot: " + reason)


def fingerprint(path, target=None):
    checksum = hashlib.sha256()
    size = lines = 0
    last = b""
    with path.open("rb") as source:
        for chunk in iter(lambda: source.read(1024 * 1024), b""):
            checksum.update(chunk)
            size += len(chunk)
            lines += chunk.count(b"\n")
            last = chunk[-1:]
            if target:
                target.write(chunk)
    return [size, lines + int(last not in (b"", b"\n")), checksum.hexdigest()]


def inventory(root, baseline):
    check(root.is_dir() and not root.is_symlink(), "invalid db root")
    key = str(baseline["metadata"]["VariableID"])
    files = {}
    months = {}
    for entry in root.iterdir():
        if entry.name.startswith(key + "."):
            check(entry.is_file() and not entry.is_symlink(), "unsafe series file")
            files[entry.name] = fingerprint(entry)
        elif re.fullmatch(r"[0-9]{4}", entry.name):
            check(entry.is_dir() and not entry.is_symlink(), "unsafe year")
            for month in entry.iterdir():
                if not re.fullmatch(r"0[1-9]|1[0-2]", month.name):
                    continue
                check(month.is_dir() and not month.is_symlink(), "unsafe month")
                source = month / (key + ".csv")
                check(not source.is_symlink(), "linked monthly file")
                if source.exists():
                    check(source.is_file(), "invalid monthly file")
                    relative = source.relative_to(root).as_posix()
                    files[relative] = fingerprint(source)
                    months[relative.rsplit("/", 1)[0]] = files[relative][:2]
    statistics = key + ".statistics.csv"
    check(statistics in files, "missing statistics")
    expected = {}
    with (root / statistics).open("rb") as stream:
        for line in stream:
            match = re.fullmatch(rb"([0-9]{4}/(?:0[1-9]|1[0-2])),([0-9]+),([0-9]+)", line.rstrip(b"\r\n"))
            check(match, "unsupported statistics format")
            month = match[1].decode("ascii")
            check(month not in expected, "duplicate month")
            expected[month] = [int(match[3]), int(match[2])]
    # Statistics may omit the still-open month. Allow local dates around a
    # UTC boundary only when the full ordered row comparison also succeeds.
    current = {datetime.fromtimestamp(baseline["end"] + offset, timezone.utc).strftime("%Y/%m")
               for offset in (-12 * 3600, 0, 14 * 3600)}
    extra = months.keys() - expected.keys()
    check(len(extra) <= 1 and extra <= current and
          all(expected.get(k) == v for k, v in months.items() if k not in extra) and
          all(months.get(k, [0, 0]) == v for k, v in expected.items()), "monthly coverage")
    check(sum(v[1] for v in months.values()) == baseline["raw"][0], "raw count")
    for level in ("hour", "day", "week", "month", "year"):
        name = f"{key}.{level}.csv"
        check(name in files and files[name][1] == baseline[level][0], "missing or incomplete " + level)
    return files


def manifest(root, baseline, version):
    check(version == "10.0", "unreviewed layout")
    return dict(version=version, baseline=baseline, files=inventory(root, baseline))


def capture(source, destination, baseline, version):
    source, destination = Path(source), Path(destination)
    check(source.resolve() not in destination.resolve().parents, "output inside db")
    record = manifest(source, baseline, version)
    destination.mkdir(mode=0o700, exist_ok=False)
    for name, signature in record["files"].items():
        target = destination / "db" / name
        target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
        with target.open("xb") as stream:
            check(fingerprint(source / name, stream) == signature, "source changed")
    for folder in (destination / "db", source):
        check(inventory(folder, baseline) == record["files"], "snapshot changed")
    data = json.dumps(record, sort_keys=True, allow_nan=False).encode()
    with (destination / "native.json").open("xb") as stream:
        stream.write(data)
    return hashlib.sha256(data).hexdigest()


def verify_native(proof, baseline):
    folders = [Path(proof[k]) for k in ("native", "nativeCopy")]
    for folder in folders:
        path = folder / "native.json"
        check(not folder.is_symlink() and not path.is_symlink(), "linked evidence")
        data = path.read_bytes()
        check(hashlib.sha256(data).hexdigest() == proof["nativeSha256"], "manifest hash")
        actual = manifest(folder / "db", baseline, proof["version"])
        check(data == json.dumps(actual, sort_keys=True, allow_nan=False).encode(), "evidence differs")
    for name in ["native.json"] + ["db/" + key for key in actual["files"]]:
        check(not (folders[0] / name).samefile(folders[1] / name), "shared copy")


def compare_values(root, key, level, rows):
    """Match the reviewed numeric CSV layout against oldest-first API rows."""
    if level == "raw":
        sources = sorted(Path(root).glob(f"[0-9][0-9][0-9][0-9]/[0-9][0-9]/{key}.csv"))
    else:
        sources = [Path(root) / f"{key}.{level}.csv"]
    for path in sources:
        check(path.is_file() and not path.is_symlink() and
              path.resolve().is_relative_to(Path(root).resolve()), "unsafe input")
        with path.open("rb") as stream:
            for line in stream:
                row = next(rows, None)
                check(row is not None, "extra native row")
                fields = line.rstrip(b"\r\n").split(b",")
                stamp = int(fields[0])
                check(row["TimeStamp"] == stamp, "stale " + level)
                if level == "raw":
                    check(len(fields) == 2, "raw fields")
                    value = json.loads(fields[1])
                    check(type(value) in (int, float) and type(row["Value"]) in (int, float)
                          and value == row["Value"], "raw value")
                else:
                    check(len(fields) == 6 and
                          (float(fields[1]), stamp + int(fields[2]), float(fields[3]),
                           stamp + int(fields[4]), float(fields[5])) ==
                          tuple(row[k] for k in ("Avg", "MinTime", "Min", "MaxTime", "Max")),
                          "aggregate value " + level)
    check(next(rows, None) is None, "missing native row " + level)
