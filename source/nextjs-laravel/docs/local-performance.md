# Local API performance on Windows

The Next.js interface runs on the host at port 3000 and proxies `/api` to
Laravel at port 8000. Slow API calls therefore also delay login, estimates,
submissions and account screens even when Next.js serves a page quickly.

The project remains bind-mounted for live PHP edits. Composer dependencies
are copied from the host `vendor` directory into the `reloop_vendor` named
volume by `docker/php/entrypoint.sh`. PHP can then read the framework from
Docker's Linux filesystem instead of making thousands of Windows filesystem
calls. No database or uploaded-file volume is involved.

On Windows, initialize or refresh the volume with
`powershell -ExecutionPolicy Bypass -File scripts/sync-docker-vendor.ps1`.
This uses the Windows Docker client's archive stream, which is much faster than
copying individual files through the bind mount. It briefly stops PHP, copies
dependencies, then starts PHP and restarts Nginx. MySQL stays running.

After initialization, start normally with `docker compose up -d`. Without the
helper the entrypoint can still copy dependencies, but that first copy can take
several minutes on Windows. Subsequent starts reuse the copy. After updating
dependencies with Composer on the host, rerun the helper. The fingerprint
covers `composer.lock`, installed-package metadata and the generated classmap.
The helper always copies the host dependencies, so it also works when editing
a dependency's source without changing package metadata.

OPcache is installed by the Dockerfile and configured in `docker/php/local.ini`.
Timestamp validation stays enabled, so PHP changes are picked up automatically
within the two-second revalidation interval. After editing PHP ini settings,
restart the app. Rebuild with `docker compose build app` when changing the image.

References: [Docker Desktop Windows filesystem guidance](https://docs.docker.com/desktop/features/wsl/best-practices/),
[PHP OPcache configuration](https://www.php.net/manual/en/opcache.configuration.php).

## Verification on 27 October 2026

Measured through the Next.js proxy with the existing MySQL database. API data
was not cached to make these measurements faster.

| Request | Before | After |
| --- | --- | --- |
| Catalog listings | 8,017 ms first sample; 2,655 ms second | 1,277 ms first request after PHP restart; 125–184 ms warm |
| Catalog models | Not measured | 81–109 ms |
| Login with the existing demo buyer | Not measured | 348 ms |
| Authenticated profile | Not measured | 84 ms |
| Trade-in request list | Not measured | 248 ms first; 81 ms second |
| Buyer order history | Not measured | 130 ms first; 89 ms second |

The benchmark's temporary authentication token was revoked with the logout
endpoint. It did not create orders, registrations, trade-ins or payments.
These are local observations, not production latency guarantees.
