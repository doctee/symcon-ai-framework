import gzip
import shutil
import tempfile
import unittest
from pathlib import Path

from native_snapshot import capture
from verify import LEVELS, STAGES, digest, encode, inspect, verify


class Recovery(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        root = Path(temp.name)
        policy = root / "policy.json"
        policy.write_bytes(b'{"1":{}}')
        self.item = dict(archive=1, id=2, status="reviewed", decision="review",
                         recoveryTest="drill", independentStorage="offline", cutover="paused")
        self.plan = dict(series=[self.item], policy=str(policy), policyHash=digest(policy.read_bytes()))
        for n, phase in enumerate((*STAGES, "copy", "reread")):
            folder = root / phase
            folder.mkdir()
            self.capture(folder, 20 if phase in ("copy", "reread") else 20+n)
            if phase == "before":
                self.item[phase] = dict(capture=str(folder), sha256=digest(encode(inspect(folder))))
            elif phase in STAGES:
                self.item[phase] = dict(capture=str(folder), reason="no effect", expected={})
            else:
                self.item["before"][phase] = str(folder)

        db = root / "frozen"
        month = db / "1970" / "01"
        month.mkdir(parents=True)
        raw = b"10,2\n10,1\n"
        (month / "2.csv").write_bytes(raw)
        (db / "2.statistics.csv").write_text(f"1970/01,2,{len(raw)}\n")
        for level in LEVELS[1:]:
            (db / f"2.{level}.csv").write_bytes(b"3,1,0,0,1,2\n")
        before = self.item["before"]
        self.baseline = inspect(before["capture"])
        self.db = db
        self.native = root / "native"
        pin = capture(db, self.native, self.baseline, "10.0")
        shutil.copytree(self.native, root / "replica")
        before.update(version="10.0", native=str(self.native),
                      nativeCopy=str(root / "replica"), nativeSha256=pin)

    def test_stale_native_value(self):
        api = self.item["before"]["capture"]
        self.assertEqual(inspect(api, self.db), self.baseline)
        (self.db / "1970/01/2.csv").write_bytes(b"10,1\n10,2\n")
        with self.assertRaisesRegex(ValueError, "raw value"):
            inspect(api, self.db)

    def test_stale_peak(self):
        (self.db / "2.day.csv").write_bytes(b"3,1,0,0,1,7\n")
        with self.assertRaisesRegex(ValueError, "aggregate value day"):
            inspect(self.item["before"]["capture"], self.db)

    def test_open_month(self):
        (self.db / "2.statistics.csv").write_bytes(b"")
        capture(self.db, self.db.parent / "open", self.baseline, "10.0")

    def test_closed_month_missing_statistics(self):
        (self.db / "2.statistics.csv").write_bytes(b"")
        with self.assertRaisesRegex(ValueError, "monthly coverage"):
            capture(self.db, self.db.parent / "other", dict(self.baseline, end=9000000), "10.0")

    def test_partial_month(self):
        (self.db / "1970/01/2.csv").unlink()
        with self.assertRaisesRegex(ValueError, "monthly coverage"):
            capture(self.db, self.db.parent / "other", self.baseline, "10.0")

    def test_missing_native(self):
        del self.item["before"]["nativeCopy"]
        with self.assertRaises(KeyError):
            verify(self.plan, "before")

    def test_missing_level(self):
        (self.native / "db/2.day.csv").unlink()
        with self.assertRaisesRegex(ValueError, "incomplete day"):
            verify(self.plan, "before")

    def test_changed_peak(self):
        replica = Path(self.item["before"]["nativeCopy"])
        (replica / "db/2.hour.csv").write_bytes(b"3,1,0,0,1,9\n")
        with self.assertRaisesRegex(ValueError, "evidence differs"):
            verify(self.plan, "before")

    def test_shared_copy(self):
        self.item["before"]["nativeCopy"] = str(self.native)
        with self.assertRaisesRegex(ValueError, "shared copy"):
            verify(self.plan, "before")

    def test_overwrite(self):
        with self.assertRaises(FileExistsError):
            capture(self.db, self.native, self.baseline, "10.0")

    def test_wrong_version(self):
        self.item["before"]["version"] = "unknown"
        with self.assertRaisesRegex(ValueError, "unreviewed"):
            verify(self.plan, "before")

    def capture(self, folder, stamp, value=1):
        m = dict(archive=1, end=15, verified=stamp, path="fixture", levels={},
                 before=dict(VariableID=2, AggregationActive=True, AggregationType=0,
                             Compaction=[], CounterIgnoreZeros=False, IsValid=True,
                             RecordCount=2, FirstTime=10, LastTime=10))
        for level in LEVELS:
            rows = ([dict(TimeStamp=10, Value=value), dict(TimeStamp=10, Value=2)]
                    if level == "raw" else [dict(TimeStamp=3, Min=0, Max=2, Avg=1,
                                                Duration=4, MinTime=3, MaxTime=4)])
            data = encode(rows)
            key = level + "-1.json.gz"
            (folder / key).write_bytes(gzip.compress(data, mtime=0))
            m["levels"][level] = dict(count=len(rows), first=rows[-1]["TimeStamp"],
                                       last=rows[0]["TimeStamp"], parts={key: digest(data)})
        (folder / "manifest.json").write_bytes(encode(m))

    def test_complete(self):
        self.assertFalse(verify(self.plan, "retained")["authorizesWrite"])

    def test_changed_same_second(self):
        self.capture(Path(self.item["rebuilt"]["capture"]), 22, value=9)
        with self.assertRaisesRegex(ValueError, "rebuilt differs: raw"):
            verify(self.plan, "retained")

    def test_hold(self):
        policy = Path(self.plan["policy"])
        policy.write_bytes(b'{"1":{"2":"migration"}}')
        self.plan["policyHash"] = digest(policy.read_bytes())
        with self.assertRaisesRegex(ValueError, "protected"):
            verify(self.plan, "before")

    def test_reuse(self):
        self.item["retained"]["capture"] = self.item["rebuilt"]["capture"]
        with self.assertRaisesRegex(ValueError, "reused"):
            verify(self.plan, "retained")

    def test_corruption(self):
        (Path(self.item["before"]["copy"]) / "hour-1.json.gz").write_bytes(gzip.compress(b"[]"))
        with self.assertRaisesRegex(ValueError, "integrity"):
            verify(self.plan, "before")

    def test_policy_drift(self):
        Path(self.plan["policy"]).write_bytes(b"{}")
        with self.assertRaisesRegex(ValueError, "policy changed"):
            verify(self.plan, "before")

    def test_expected_change(self):
        folder = Path(self.item["retained"]["capture"])
        self.capture(folder, 23, value=9)
        self.item["retained"]["expected"] = {"raw": inspect(folder)["raw"]}
        self.assertEqual(verify(self.plan, "retained")["series"], 1)

    def test_partial(self):
        del self.item["before"]["reread"]
        with self.assertRaises(KeyError):
            verify(self.plan, "before")


if __name__ == "__main__":
    unittest.main()
