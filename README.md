# OmniFetch — Universal Media Downloader (PHP 8.x / InfinityFree)

A lightweight, modular, security-hardened Universal Media Downloader built for **InfinityFree** free shared hosting using PHP 8.x, HTML5, CSS3, and Vanilla JavaScript.

---

## 1. API Provider Configuration

Edit `htdocs/config/providers.php`:

1. **Out-of-the-Box Public Providers (No API Key Required)**:
   - **Direct Media URLs (`direct`)**: Works immediately via HTTP `HEAD` inspection for `.mp4`, `.webm`, `.mp3`, `.m4a`, `.jpg`, `.png`, `.webp`.
   - **TikTok (`tikwm_public`)**: Uses the public TikWM JSON API (`https://www.tikwm.com/api/`) for MP4/MP3 extraction.
   - **Twitter / X (`fxtwitter_public`)**: Uses the public FxTwitter API (`https://api.fxtwitter.com`) for public post video/image attachments.
   - **YouTube (`piped_public`)**: Uses a public Piped API instance (`https://api.piped.private.coffee`) for unblocked/LBRY-cached videos (note: public Piped nodes may hit YouTube anti-bot `LOGIN_REQUIRED` limits on some videos).
2. **Authenticated Providers (Required for Instagram, Facebook, Pinterest, Vimeo, Dailymotion, and Reliable YouTube)**:
   - **Cobalt API (`cobalt_primary`)**: Public `https://api.cobalt.tools/` now requires Turnstile/JWT authentication (`error.api.auth.jwt.missing`). Point `endpoint` to your self-hosted Cobalt instance or set your authorized `api_key`.
   - **RapidAPI (`rapidapi_social`)**: Subscribe to an authorized media metadata API on RapidAPI (e.g., `social-download-all-in-one`), set `enabled => true`, and add your `api_key` and `host`.

> **Note:** If a platform's public API is unavailable or rate-limited, the provider chain automatically falls back to the next enabled provider.

---

## 2. InfinityFree Deployment Instructions

1. Log in to your **InfinityFree** Control Panel (VistaPanel) and open **File Manager** (or connect via FTP).
2. Upload the contents of `htdocs/` into your domain's `htdocs/` directory.
3. Ensure `htdocs/cache/` is writable by PHP (created automatically on first request, or create it with `0750` permissions).
4. Edit `htdocs/config/config.php`:
   - Update `app.url` to your InfinityFree domain (e.g., `https://yourdomain.infinityfreeapp.com`).
   - Replace `security.csrf_secret` with a random 64-character hex string.
   - Update `security.allowed_origins` to include your domain.
5. Update `robots.txt` and `sitemap.xml` with your domain URL.

---

## 3. Security & Performance Audit

- **SSRF Protection**: `validate_public_url()` blocks non-HTTP(S) schemes, embedded credentials, `localhost`, and private/reserved IPv4/IPv6 ranges via DNS resolution.
- **Hostname Allowlisting**: Only configured platform hostnames (or validated direct media URLs) are accepted.
- **CSRF Protection**: Per-session HMAC-SHA256 CSRF token verified on every `POST /api/metadata.php` request.
- **XSS & Header Hardening**: All HTML output is escaped with `e()` (`htmlspecialchars`), paired with `Content-Security-Policy`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and `Referrer-Policy`.
- **Zero Media Proxying**: Large video/audio files are never downloaded or proxied through InfinityFree; the browser downloads directly from the authorized media provider.
- **Short Timeouts & Caching**: cURL timeouts are capped at 10s (`connect_timeout_sec: 5`), and metadata is cached for 5 minutes in `htdocs/cache/` to prevent duplicate API calls.

---

## 4. Error-Handling Documentation

| HTTP Status | Cause | Response |
| :--- | :--- | :--- |
| `400` | Invalid URL, SSRF attempt, or unsupported platform | `{"ok":false,"error":"..."}` |
| `403` | Invalid/missing CSRF token or disallowed CORS origin | `{"ok":false,"error":"..."}` |
| `405` | Non-POST request to `/api/metadata.php` | `{"ok":false,"error":"Method not allowed."}` |
| `422` | Upstream API error, expired link, or unavailable media | `{"ok":false,"error":"..."}` |
| `429` | IP rate limit exceeded (`Retry-After` header included) | `{"ok":false,"error":"Rate limit exceeded..."}` |

---

## 5. Estimated InfinityFree Resource Consumption

- **Disk Space**: ~150 KB for all source files + <5 MB for short-lived JSON cache/rate-limit files.
- **Database**: 0 MySQL queries (file-based cache & rate limiting).
- **Bandwidth**: Minimal (HTML/CSS/JS + JSON metadata only; 0 media bytes proxied).
- **PHP Execution**: <0.2s for cached responses; 1–4s for upstream API calls (well within InfinityFree's 20–30s PHP timeout).
