#!/usr/bin/env python3
"""
Lightweight FFmpeg RTMP relay worker for CricApp Live Broadcast.
Watches a session directory for sequential WebM chunks (000001.bin, ...)
and pipes them continuously to FFmpeg -> YouTube Live / Facebook Live RTMP(S).
"""

import argparse
import json
import os
import re
import signal
import subprocess
import sys
import time
from pathlib import Path


def sanitize_rtmp_error(text: str) -> str:
    if not text:
        return ""
    # Redact stream keys after /live2/ or /rtmp/ or /app/
    cleaned = re.sub(r"(/(?:live2|rtmp|app)/)[^\s|\"']+", r"\1***", text)
    return cleaned[-600:]


def build_ffmpeg_output_args(targets: list[str]) -> list[str]:
    clean_targets = [t.strip() for t in targets if isinstance(t, str) and t.strip()]
    if not clean_targets:
        raise ValueError("No RTMP targets provided")

    if len(clean_targets) == 1:
        return ["-f", "flv", clean_targets[0]]

    # FFmpeg tee muxer streams simultaneously to YouTube + Facebook from a single encode
    tee_items = []
    for url in clean_targets:
        escaped = url.replace(":", "\\:") if False else url
        tee_items.append(f"[f=flv:onfail=ignore]{escaped}")

    return ["-f", "tee", "-map", "0:v", "-map", "0:a?", "|".join(tee_items)]


def write_status(status_path: Path, payload: dict) -> None:
    tmp_path = status_path.with_suffix(".tmp")
    tmp_path.write_text(json.dumps(payload), encoding="utf-8")
    os.replace(tmp_path, status_path)


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--session-dir", required=True)
    args = parser.parse_args()

    session_dir = Path(args.session_dir)
    chunks_dir = session_dir / "chunks"
    config_path = session_dir / "config.json"
    status_path = session_dir / "status.json"
    stop_flag = session_dir / "stop.flag"
    stderr_log = session_dir / "ffmpeg.log"

    if not config_path.exists():
        write_status(status_path, {"status": "error", "error": "Missing config.json", "updatedAt": int(time.time())})
        return 1

    config = json.loads(config_path.read_text(encoding="utf-8"))
    targets = config.get("targets", [])
    platforms = config.get("platforms", [])

    status = {
        "sessionId": config.get("sessionId", ""),
        "roomId": config.get("roomId", ""),
        "status": "starting",
        "platforms": platforms,
        "chunksSent": 0,
        "bytesSent": 0,
        "error": "",
        "startedAt": int(time.time()),
        "updatedAt": int(time.time()),
    }
    write_status(status_path, status)

    try:
        out_args = build_ffmpeg_output_args(targets)
    except Exception as exc:
        status["status"] = "error"
        status["error"] = str(exc)
        status["updatedAt"] = int(time.time())
        write_status(status_path, status)
        return 1

    ffmpeg_cmd = [
        "ffmpeg",
        "-hide_banner",
        "-loglevel",
        "warning",
        "-fflags",
        "+genpts+nobuffer",
        "-i",
        "pipe:0",
        "-c:v",
        "libx264",
        "-preset",
        "veryfast",
        "-tune",
        "zerolatency",
        "-pix_fmt",
        "yuv420p",
        "-b:v",
        "2000k",
        "-maxrate",
        "2500k",
        "-bufsize",
        "4000k",
        "-g",
        "50",
        "-r",
        "25",
        "-c:a",
        "aac",
        "-b:a",
        "128k",
        "-ar",
        "44100",
        "-ac",
        "2",
        *out_args,
    ]

    log_file = open(stderr_log, "wb")
    try:
        proc = subprocess.Popen(
            ffmpeg_cmd,
            stdin=subprocess.PIPE,
            stdout=subprocess.DEVNULL,
            stderr=log_file,
            bufsize=0,
        )
    except Exception as exc:
        log_file.close()
        status["status"] = "error"
        status["error"] = f"Failed to start FFmpeg: {exc}"
        status["updatedAt"] = int(time.time())
        write_status(status_path, status)
        return 1

    running = True

    def handle_sig(*_args):
        nonlocal running
        running = False

    signal.signal(signal.SIGTERM, handle_sig)
    signal.signal(signal.SIGINT, handle_sig)

    next_seq = 1
    last_chunk_time = time.time()
    idle_timeout = 45.0

    try:
        while running:
            if stop_flag.exists():
                break

            if proc.poll() is not None:
                err_tail = ""
                try:
                    err_tail = stderr_log.read_text(encoding="utf-8", errors="replace")
                except Exception:
                    pass
                status["status"] = "error"
                status["error"] = sanitize_rtmp_error(err_tail) or f"FFmpeg exited with code {proc.returncode}"
                status["updatedAt"] = int(time.time())
                write_status(status_path, status)
                return 1

            chunk_file = chunks_dir / f"{next_seq:06d}.bin"
            if chunk_file.exists():
                try:
                    data = chunk_file.read_bytes()
                    if data and proc.stdin:
                        proc.stdin.write(data)
                        proc.stdin.flush()
                        status["chunksSent"] += 1
                        status["bytesSent"] += len(data)
                        if status["status"] != "live":
                            status["status"] = "live"
                    chunk_file.unlink(missing_ok=True)
                    next_seq += 1
                    last_chunk_time = time.time()
                    status["updatedAt"] = int(last_chunk_time)
                    write_status(status_path, status)
                    continue
                except BrokenPipeError:
                    err_tail = ""
                    try:
                        err_tail = stderr_log.read_text(encoding="utf-8", errors="replace")
                    except Exception:
                        pass
                    status["status"] = "error"
                    status["error"] = sanitize_rtmp_error(err_tail) or "RTMP stream pipe closed"
                    status["updatedAt"] = int(time.time())
                    write_status(status_path, status)
                    return 1
            else:
                # Handle out-of-order skip if a chunk was missed after 2 seconds
                later = sorted(chunks_dir.glob("*.bin"))
                if later:
                    try:
                        earliest_seq = int(later[0].stem)
                        if earliest_seq > next_seq and (time.time() - last_chunk_time) > 2.0:
                            next_seq = earliest_seq
                            continue
                    except ValueError:
                        pass

                if (time.time() - last_chunk_time) > idle_timeout:
                    break

                time.sleep(0.08)

        status["status"] = "stopped"
        status["updatedAt"] = int(time.time())
        write_status(status_path, status)
    finally:
        try:
            if proc.stdin:
                proc.stdin.close()
        except Exception:
            pass
        try:
            proc.wait(timeout=5)
        except Exception:
            proc.kill()
        log_file.close()

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
