"""
Waits for work and starts analyze.py when there is some (see README.md).

This process stays small (only Python and the database driver): the model is loaded by analyze.py, which runs as a
separate process and exits when everything is analyzed, so its memory is returned to the system right away.

Work is announced by PHP with NOTIFY beatstream_analyzer after an upload. As a fallback (e.g. a notification sent
while the database connection was down), the database is also checked every ANALYZER_POLL_SECONDS.
"""

import logging
import os
import subprocess
import sys
import time

import psycopg

from common import CHANNEL, connect, has_work, setup_logging

POLL_SECONDS = max(10, int(os.environ.get("ANALYZER_POLL_SECONDS", "3600")))

log = logging.getLogger("watcher")


def run_analysis() -> None:
	started = time.monotonic()
	result = subprocess.run([sys.executable, "-u", os.path.join(os.path.dirname(__file__), "analyze.py")])
	elapsed = time.monotonic() - started
	if result.returncode != 0:
		log.warning("analyze.py exited with code %d after %.0f s", result.returncode, elapsed)
		# Don't restart a crashing analysis in a tight loop
		time.sleep(60)
	else:
		log.info("Analysis finished after %.0f s", elapsed)


def main() -> None:
	setup_logging()
	log.info("Waiting for work (NOTIFY %s, checking every %d s)", CHANNEL, POLL_SECONDS)
	failures = 0
	while True:
		try:
			with connect() as conn:
				conn.execute(f"LISTEN {CHANNEL}")
				failures = 0
				while True:
					if has_work(conn):
						run_analysis()
						# Notifications that arrived meanwhile were for work that is done now
						for _ in conn.notifies(timeout=0):
							pass
						continue
					for _ in conn.notifies(timeout=POLL_SECONDS, stop_after=1):
						pass
		except psycopg.Error as error:
			# Not reachable yet, or the tables don't exist yet (the PHP container applies the migrations when it starts)
			failures += 1
			delay = min(300, 5 * failures)
			message = (str(error).strip() or type(error).__name__).splitlines()[0]
			log.warning("Database not ready (%s), retrying in %d s", message, delay)
			time.sleep(delay)


if __name__ == "__main__":
	try:
		main()
	except KeyboardInterrupt:
		pass
