"""CI-only, localhost HTTP regression and RC5/RC6 comparison.

Uses the pre-created disposable WordPress/MariaDB site. No external traffic or
production instrumentation. The benchmark does not represent cached HITs.
"""
import concurrent.futures
import contextlib
import json
import os
from pathlib import Path
import shutil
import signal
import socket
import statistics
import subprocess
import tempfile
import time
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
SITE = Path("/tmp/ncg-wp-test")
PLUGIN = SITE / "wp-content/plugins/news-cache-guard"
BASE = "fa8a4c78a065833c102d6d716095f6fe63a9ccdc"
WP = ["php", "/tmp/wp-cli.phar", "--path=" + str(SITE), "--user=admin"]
REPORT = ROOT / "engineering-reports/wp-http.json"

def wp(*args):
    return subprocess.check_output(WP + list(args), text=True).strip()

@contextlib.contextmanager
def server(log, rows):
    env = dict(os.environ, PHP_CLI_SERVER_WORKERS="4", NCG_REQUEST_REPORT=str(rows))
    with log.open("w") as output:
        proc = subprocess.Popen(
            ["php", "-d", "opcache.enable_cli=0", "-d",
             "auto_prepend_file=" + str(ROOT/"engineering/wp-http-probe.php"),
             "-S", "localhost:8080", "-t", str(SITE)],
            env=env, stdout=output, stderr=output, start_new_session=True)
        try:
            for _ in range(100):
                if proc.poll() is not None:
                    raise RuntimeError("Local PHP server exited")
                try:
                    with socket.create_connection(("localhost",8080), timeout=.2):
                        break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError("Local PHP server unavailable")
            yield
        finally:
            with contextlib.suppress(ProcessLookupError):
                os.killpg(proc.pid,signal.SIGTERM)
            proc.wait(timeout=10)

def read(post_id, expected=None):
    req = urllib.request.Request(
        "http://localhost:8080/?p=" + post_id,
        headers={"X-NCG-Benchmark":"1","User-Agent":"NCG-CI-local-benchmark"})
    with urllib.request.urlopen(req, timeout=15) as response:
        if response.status != 200 or not response.url.startswith("http://localhost:8080/"):
            raise RuntimeError("Unexpected response")
        body = response.read().decode("utf-8",errors="replace")
    if expected and expected not in body:
        raise RuntimeError("Expected published fixture is absent")
    return body

def measure(post_id, rows):
    for _ in range(12):
        read(post_id,"NCG-original-fixture-9148")
    samples = [json.loads(line) for line in rows.read_text().splitlines()]
    if len(samples)<12 or any(x["status"]!=200 or x["queries"] is None for x in samples):
        raise RuntimeError("Missing/invalid real WordPress samples")
    return {"samples":len(samples), "median":{k:statistics.median(x[k] for x in samples)
        for k in ["wall_ms","cpu_ms","peak_bytes","queries"]}, "raw":samples}

def main():
    # Refuse arbitrary external paths or non-CI execution.
    if os.environ.get("GITHUB_ACTIONS")!="true" or not PLUGIN.is_dir():
        raise SystemExit("This test requires the isolated GitHub CI WordPress site")
    REPORT.parent.mkdir(exist_ok=True)
    post = wp("post","create","--post_title=NCG HTTP benchmark","--post_content=NCG-original-fixture-9148",
              "--post_status=publish","--porcelain")
    if not post.isdigit():
        raise RuntimeError("Invalid fixture post ID")
    result = {"scope":"Uncached localhost PHP HTTP requests; no Cloudways or Redis claim"}
    try:
        with tempfile.TemporaryDirectory(prefix="ncg-http-") as tmp:
            d=Path(tmp)
            old=d/"candidate"
            archive=d/"baseline.tar"
            with archive.open("wb") as out:
                subprocess.run(["git","archive",BASE,"news-cache-guard"],cwd=ROOT,stdout=out,check=True)
            shutil.move(str(PLUGIN),str(old))
            try:
                subprocess.run(["tar","-xf",str(archive),"-C",str(d)],check=True)
                shutil.move(str(d/"news-cache-guard"),str(PLUGIN))
                with server(d/"rc5.log",d/"rc5.jsonl"):
                    result["rc5"]=measure(post,d/"rc5.jsonl")
            finally:
                if PLUGIN.exists():
                    shutil.rmtree(PLUGIN)
                shutil.move(str(old),str(PLUGIN))
            with server(d/"rc6.log",d/"rc6.jsonl"):
                result["rc6"]=measure(post,d/"rc6.jsonl")
                with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
                    reads=[pool.submit(read,post) for _ in range(8)]
                    wp("post","update",post,"--post_content=NCG-corrected-fixture-9148")
                    for job in reads:
                        body=job.result()
                        if not any(x in body for x in ["NCG-original-fixture-9148","NCG-corrected-fixture-9148"]):
                            raise RuntimeError("Invalid response during correction")
                    list(pool.map(lambda _:read(post,"NCG-corrected-fixture-9148"),range(8)))
                result["concurrent_correction"]="passed (8 overlapping + 8 post-correction reads)"
    finally:
        wp("post","delete",post,"--force")
        REPORT.write_text(json.dumps(result,indent=2)+"\n")
    print(json.dumps({k: v.get("median",v) if isinstance(v,dict) else v for k,v in result.items()},indent=2))

if __name__=="__main__":
    main()
