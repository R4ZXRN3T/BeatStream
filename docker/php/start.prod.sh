#!/bin/bash
# Default command of the release image: runs PHP-FPM and nginx side by side in one container.
# bash, not BusyBox sh: BusyBox's "wait -n" does not return when a child is killed by a signal.
#
# - "docker stop" (SIGTERM/SIGINT) shuts both down gracefully (SIGQUIT: finish running requests first).
# - If one of them dies, the other is stopped too and the container exits with its status, so the restart policy
#   ("restart: unless-stopped") brings up a fresh container instead of leaving a half-working one.

php-fpm --nodaemonize &
fpm_pid=$!

nginx -g 'daemon off;' &
nginx_pid=$!

stopping=0
graceful_stop() {
	stopping=1
	kill -QUIT "$nginx_pid" "$fpm_pid" 2>/dev/null
}
trap graceful_stop TERM INT QUIT

# Returns when the first process exits (or a trapped signal interrupts it)
wait -n "$fpm_pid" "$nginx_pid"
status=$?

if [ "$stopping" -eq 0 ]; then
	echo "beatstream: php-fpm or nginx exited unexpectedly (status $status), stopping the container" >&2
	kill -QUIT "$nginx_pid" "$fpm_pid" 2>/dev/null
else
	status=0
fi

# Wait until both are gone (wait is interrupted again if another signal arrives, so loop)
while kill -0 "$fpm_pid" 2>/dev/null || kill -0 "$nginx_pid" 2>/dev/null; do
	wait
done

exit "$status"
