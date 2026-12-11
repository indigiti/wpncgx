"""Compare trusted local source checkouts; include-only PHP CLI, not WordPress."""
import json, pathlib, statistics, subprocess, sys
root = pathlib.Path(__file__).resolve().parent
def sample(plugin):
    rows = [json.loads(subprocess.check_output(["php", "-d", "opcache.enable_cli=0", str(root/"bootstrap-probe.php"), plugin], text=True)) for _ in range(15)]
    return {k: statistics.median(row[k] for row in rows) for k in rows[0]}
if len(sys.argv) != 3:
    raise SystemExit("usage: compare-bootstrap.py BASE_PLUGIN CANDIDATE_PLUGIN")
base, candidate = map(sample, sys.argv[1:])
print(json.dumps({"scope":"include-only isolated PHP CLI; not WordPress or host CPU/RAM","samples_per_version":15,"baseline":base,"candidate":candidate},indent=2))
if candidate["include_files"] > base["include_files"]:
    raise SystemExit("Bootstrap file count increased; review before release")
if candidate['allocated_bytes_delta'] > base['allocated_bytes_delta'] * 1.10 + 16384:
    raise SystemExit('Isolated bootstrap allocation exceeded baseline budget')
