Live helper chat
==============

It's an open-source powered application, which brings simplicity and usability in one place. With live helper chat you can bring live support on your site for free. http://livehelperchat.com.

[![Apple store](https://livehelperchat.com/design/defaulttheme/images/apps/apple.svg)](https://apps.apple.com/us/app/id1530399116) [![Google Play](https://livehelperchat.com/design/defaulttheme/images/apps/google-play.png?v=2)](https://play.google.com/store/apps/details?id=com.livehelperchat.chat) [![Deploy to DO](https://mp-assets1.sfo2.digitaloceanspaces.com/deploy-to-do/do-btn-blue.svg)](https://marketplace.digitalocean.com/apps/live-helper-chat/?refcode=09c74421e3c2&utm_campaign=Referral_Invite&utm_medium=Referral_Program&utm_source=CopyPaste)

[![Codemagic build status](https://api.codemagic.io/apps/5f50c50be2db272d7690ae45/5f50c50be2db272d7690ae44/status_badge.svg)](https://codemagic.io/apps/5f50c50be2db272d7690ae45/5f50c50be2db272d7690ae44/latest_build)

## Need help?
* Documentation - https://doc.livehelperchat.com
* Forum/Discussions - https://github.com/LiveHelperChat/livehelperchat/discussions
* Chat (Discord) https://discord.gg/YsZXQVh
* [Laravel version of Live Helper Chat](https://github.com/LiveHelperChat/livehelperchat_laravel)

## Demo

http://livehelperchat.com/demo-12c.html

## Integrations

 * [Mobile app](https://github.com/LiveHelperChat/lhc_messenger) flutter
 * [Agora - Voice & Video & ScreenShare](https://doc.livehelperchat.com/docs/voice-video-screenshare) powered by [agora](https://www.agora.io/en/), paid
 * [Jitsi - Voice & Video & ScreenShare](https://doc.livehelperchat.com/docs/integrating/jitsi) powered by [jitsi](https://jitsi.org/), Free out of the box integration
 * [Rest API](https://api.livehelperchat.com)
 * [Bot](https://doc.livehelperchat.com/docs/how-to-use-bot) with possibility to integrate any third party AI
 * [Telegram](https://github.com/LiveHelperChat/telegram)
 * [Rasa](https://doc.livehelperchat.com/docs/bot/rasa-integration)
 * [Mattermost](https://github.com/LiveHelperChat/mattermost)
 * [Facebook messenger](https://github.com/LiveHelperChat/fbmessenger)
 * [Facebook WhatsApp](https://github.com/LiveHelperChat/fbmessenger#whatsapp-configuration)
 * [Google Business Message](https://github.com/LiveHelperChat/GoogleBusinessMessage)
 * [Insult detection](https://github.com/LiveHelperChat/lhcinsult) powered by [DeepPavlov.ai](https://demo.deeppavlov.ai/#/en/insult) and [NudeNet](https://github.com/notAI-tech/NudeNet)
 * [SMS, WhatsApp](https://github.com/LiveHelperChat/twilio) (Twilio based)
 * [WhatsApp](https://doc.livehelperchat.com/docs/integrating/whatsapp) open-wa based.
 * [Elasticsearch](https://github.com/LiveHelperChat/elasticsearch) get statistic for millions of chats in seconds
 * [Node.js](https://github.com/LiveHelperChat/NodeJS-Helper)
 * [Docker](https://github.com/LiveHelperChat/docker-standalone)
 * [Background worker for heavy tasks](https://github.com/LiveHelperChat/lhc-php-resque) offload Rest API calls
 * Integrate any [third party Rest API](https://doc.livehelperchat.com/docs/bot/rest-api)
 * [Google Authentication](https://github.com/LiveHelperChat/lhcgoogleauth) login using Google account
 * [2FA](https://github.com/LiveHelperChat/2fa) `Authenticator` mobile app support
 * [Amazon S3](https://github.com/LiveHelperChat/amazon-s3) scale infinitely by storing app files in the cloud
 * [Desktop app](https://github.com/LiveHelperChat/electron) written with electron
 * [Sentiment analysis using DeepPavlov](https://github.com/LiveHelperChat/sentiment)
 * [Shopify integration](https://github.com/LiveHelperChat/pluginshopify) 
 * [MessageBird integration](https://doc.livehelperchat.com/docs/integrating/messagebird-whatsapp/) 
 * [CloudTalk integration](https://doc.livehelperchat.com/docs/integrating/cloudtalk/) 
 * [Chat API integration](https://doc.livehelperchat.com/docs/integrating/chat-api-com/) 

## Development tooling and CI

Every push and pull request runs `.github/workflows/ci.yml`:

 * **PHP syntax** - `php -l` over the whole application on PHP 7.4, 8.1 and 8.3.
 * **Unit tests** - PHPUnit (`lhc_web/tests`, config in `lhc_web/phpunit.xml.dist`).
 * **PHPStan** - static analysis of the paths listed in `lhc_web/phpstan.neon.dist` (advisory until the first green run).
 * **Install + login smoke test** - installs a fresh copy through `cli/install-cli.php` against MariaDB, then exercises the login page, the brute-force throttle, the REST API login and the admin settings page (`.github/scripts/smoke-login.sh`).
 * **Docker Compose stack** - builds the image, boots MariaDB + web + scheduler from scratch, logs in, checks the schema is in sync and no secret was persisted, and recreates the web container to prove a redeploy keeps the installation (`.github/scripts/smoke-compose.sh`).

Developer tools live in `lhc_web/tools/composer.json` so the application's own `composer.json`/`composer.lock` stay untouched:

```
cd lhc_web
composer install -d tools
tools/vendor/bin/phpunit
tools/vendor/bin/phpstan analyse
```

### Production deployment with Docker Compose

The full runbook (server, first deployment, go-live checklist, updates, rollback, backups, monitoring) is in [DEPLOYMENT.md](DEPLOYMENT.md). Upstream security fixes ported into this fork, and the behaviour changes they bring, are listed in [SECURITY-UPSTREAM-SYNC.md](SECURITY-UPSTREAM-SYNC.md). The optional self-hosted AI assistant (reply suggestions and automatic answers using vLLM or Ollama on your GPU) is described in [AI-ASSISTANT.md](AI-ASSISTANT.md). Quick start:

```
cp .env.example .env        # set the passwords and LHC_SECRET_HASH
docker compose up -d --build
```

This starts MariaDB, the web container and a scheduler container that runs the background jobs (workflow, department availability, login monitoring, transfers every minute; anonymisation and archiving every hour) without system cron. On first boot the web container installs Live Helper Chat and creates the administrator from `LHC_ADMIN_*`. On every start it applies the bundled database schema (`LHC_AUTO_MIGRATE=1`), so a redeploy of a newer image upgrades the database automatically. Run `docker compose exec web php cli/update-db.php --dry-run` to preview pending schema changes.

The web port binds to localhost by default. Publish it through a TLS-terminating reverse proxy and set `LHC_PROXY_MODE=1` only when that proxy is trusted. Uploaded files live in the `lhc-uploads` volume, the settings file in `lhc-data`, the database in `lhc-db`; back up all three.

#### Configuration through environment variables

Database credentials and secrets can come from the environment instead of `settings/settings.ini.php`, for containers and any other deployment. Values from the environment are used at runtime and never written back to the settings file. Each variable also accepts a `<NAME>_FILE` form pointing to a file (Docker and Kubernetes secrets).

| Variable | Setting |
|---|---|
| `LHC_DB_HOST`, `LHC_DB_PORT`, `LHC_DB_USER`, `LHC_DB_PASSWORD`, `LHC_DB_DATABASE` | database connection |
| `LHC_SECRET_HASH` | `site.secrethash` |
| `LHC_HEALTH_TOKEN` | token for detailed health output |
| `LHC_METRICS_TOKEN` | enables the Prometheus metrics endpoint |
| `LHC_HSTS_MAX_AGE` | Strict-Transport-Security max-age on HTTPS responses |
| `LHC_PROXY_MODE` | trust `X-Forwarded-For` (behind a trusted proxy only) |
| `LHC_TRUSTED_PROXIES` | comma separated proxy addresses or ranges allowed to set the client IP; empty trusts only loopback and private addresses |
| `LHC_PROXY_HEADER` | header holding the client IP, e.g. `HTTP_CF_CONNECTING_IP` (default `HTTP_X_FORWARDED_FOR`) |
| `LHC_CSP_REPORT_ONLY` | `1` sends the back office Content-Security-Policy as report-only (violations go to the audit log) |
| `LHC_TRUSTED_HOST_PATTERNS` | comma separated regular expressions for host names allowed in generated links |
| `LHC_DEBUG_OUTPUT` | debug output |
| `LHC_REDIS_HOST`, `LHC_REDIS_PORT`, `LHC_REDIS_PASSWORD` | Redis connection |

### Requirements and Docker image

PHP 8.2 or newer is required (`lhc_web/composer.lock` is resolved for PHP 8.3). The root `Dockerfile` builds a production image on `php:8.3-apache` with the Composer dependencies installed in a build stage, opcache enabled and a container `HEALTHCHECK` on the health endpoint below.

### Health endpoint

`GET /index.php/system/health` returns HTTP 200 and `{"status":"ok"}` when the database answers and the writable directories are writable, otherwise HTTP 503 and `{"status":"fail"}`. It is safe to expose to load balancers and uptime monitors: it carries no versions, paths or hostnames. Per-check details (database latency, directory status, cache backend) are included for a logged-in operator, or when `?token=` matches the `health_token` value in `settings/settings.ini.php`.

### Monitoring (Prometheus)

Set `LHC_METRICS_TOKEN` (or `metrics_token` in `settings.ini.php`) to enable `GET /index.php/system/metrics`; send the token as `Authorization: Bearer <token>`. Without a configured token the endpoint returns 404, with a wrong one 401. All values are gauges computed at scrape time, so any number of web containers can be scraped:

| Metric | Meaning |
|---|---|
| `lhc_up` | application and database reachable |
| `lhc_chats{state="pending\|active\|bot"}` | chats currently in each state |
| `lhc_pending_chat_oldest_seconds` | how long the longest waiting visitor has waited |
| `lhc_chats_started_last_hour`, `lhc_chat_wait_seconds_avg_last_hour` | volume and average time to accept |
| `lhc_operators_online`, `lhc_operators_logged_in` | operators visible as online / active including invisible |
| `lhc_login_locks_active` | identifiers locked by brute-force protection |
| `lhc_db_query_seconds` | database round-trip latency |

Useful alerts: `lhc_pending_chat_oldest_seconds > 120`, `lhc_operators_online == 0` during business hours, and a failed scrape or `lhc_up == 0`.

### Security headers

Back-office pages send `Referrer-Policy: strict-origin-when-cross-origin` so chat and visitor URLs do not leak to third-party sites. Set `LHC_HSTS_MAX_AGE` (or `hsts_max_age`) to send `Strict-Transport-Security` on HTTPS responses once TLS works end to end. Session cookies already get the `Secure` flag on HTTPS.

### Data retention and GDPR requests

*System configuration -> Data retention (GDPR)* sets a retention policy that the hourly `cron/data_retention` job applies to closed chats, live and archived (the Docker scheduler runs it automatically):

* **Anonymise after N days.** Blanks visitor and bot messages and their form data, messaging-channel payloads and free-text survey answers; clears name, e-mail, phone, IP, user agent, referrers, chat variables, additional data, operator remarks, geo position and typing preview; deletes uploaded files and visitor tracking. Country and time zone stay for statistics. Operator messages can be blanked too.
* **Delete after M days.** Removes the chat with its messages and files.

*Data subject requests (export / erase)* finds every live and archived chat of a person by e-mail address or phone number (phone numbers match when they are the same number in any notation, e.g. `+44 7700 900123` and `0044 7700900123`; set the country calling code in the retention settings so national numbers such as `07700 900123` match too). **Export** downloads a JSON file with their chats, messages and file names (right of access / portability). **Erase** permanently deletes them after the identifier is typed again (right to erasure). The same is scriptable for ticket automation:

```
php cli/gdpr.php find   jane@example.com
php cli/gdpr.php export jane@example.com > jane.json
php cli/gdpr.php erase  jane@example.com --yes
php cli/gdpr.php retention
```

Every run, export and erasure is written to the audit log; for subject requests the log keeps a SHA-256 hash of the identifier, not the identifier itself. Permissions: `lhgdpr/configure` and `lhgdpr/subject_requests`.

### Single sign-on (OpenID Connect)

Operators can sign in through any OpenID Connect provider (Microsoft Entra ID, Okta, Keycloak, Google Workspace, Auth0, ...). Configure it under *System configuration -> Single sign-on*: register Live Helper Chat at the provider with the redirect URI shown on that page, then enter the issuer URL, client ID and client secret. Everything else comes from OIDC discovery. The login page gets a single sign-on button; the password form can be hidden (append `/(local)/1` to the login URL for a break-glass local login).

Accounts are matched by username, then by e-mail, and can be created automatically on first sign-in with a default group. Provider groups map to Live Helper Chat groups (`provider-group=1,2`, one per line) and can be re-applied on every sign-in. Sign-ins and refusals are written to the audit log. The implementation uses the authorization code flow with PKCE and verifies RS256 ID tokens against the provider's JWKS without any third-party library. The CI smoke test runs the whole flow against a mock provider.

### Scoped, expiring REST API keys

REST API keys (Rest API -> API keys) can now be limited to a list of endpoints and given an expiry date. A key with no endpoints checked keeps full access, so existing keys behave as before. Expired keys get HTTP 401, out-of-scope calls get HTTP 403, both are written to the audit log, and every key records when it was last used so unused keys can be found and revoked.

### Security audit trail

Security-relevant actions are always written to the audit log (System configuration -> Audit log) with the acting operator, IP address and request: chat deletions, chat exports (XLS and the export API), role changes, password policy changes, login lockouts and unlocks, and rejected API key calls.

### Brute-force protection for operator logins

Failed logins (web and REST API, including Basic-auth API requests) are counted per IP address and per username from that IP address. The username counter is tied to the source address on purpose, so nobody can lock a real operator out by failing logins for their name. When a limit is reached inside the time window further attempts are rejected for the lock duration; every consecutive lock doubles the duration up to a maximum. Locks expire on their own and never disable the account, unlike the older "maximum number of failed logins" option. Limits, durations and active locks (with an unlock button) are managed under *System configuration -> Password requirements*. Defaults: 20 attempts per IP, 5 per username from one IP, 15 minute window, 15 minute first lock, 24 hour maximum lock. Expired records are pruned by the `cron/login_monitoring` cron job.

## Quick development guide
 * After app is installed disable cache and enable debug output. 
   * https://github.com/LiveHelperChat/livehelperchat/blob/master/lhc_web/settings/settings.ini.default.php#L13-L16
   * Change the following values to
    ```
    * debug_output => true
   * templatecache => false
   * templatecompile => false
   * modulecompile => false
   ```
 * To compile JS from lhc_web folder execute. This will compile main JS and old widget javascript files.
   * `npm install && gulp`
 * To compile new widget V2
   * There is two apps [wrapper](https://github.com/LiveHelperChat/livehelperchat/tree/master/lhc_web/design/defaulttheme/widget/wrapper) and [widget](https://github.com/LiveHelperChat/livehelperchat/tree/master/lhc_web/design/defaulttheme/widget/react-app)
   * `cd lhc_web/design/defaulttheme/widget/wrapper && npm install && npm run build`
   * `cd lhc_web/design/defaulttheme/widget/react-app && npm install && npm run build && npm run build-ie`
 * To recompile back office React APP (Left toolbar, Group Chat etc...)
   * `cd lhc_web/design/defaulttheme/js/admin &&  npm run build`
 * Recompile static JS/CSS files. This is required if you change core JS files. It also avoids missing CSS/JS files if more than one server is used.
   * `php cron.php -s site_admin -c cron/util/generate_css -p 1 && gulp js-static`
 * ORM - https://doc.livehelperchat.com/docs/development/orm
 * Common classes - https://doc.livehelperchat.com/docs/development/common-classes
 * To recompile everything at once
   * `cd lhc_web/ && ./deploy.sh`

## Extensions
https://github.com/LiveHelperChat

## Translations contribution
https://explore.transifex.com/remigijus-kiminas/live-helper-chat/

## Folders structure

 * Directories content:
  * lhc_web - WEB application folder.
 
## Features

Few main features

 * [Bot](https://doc.livehelperchat.com/docs/how-to-use-bot) with possibility to integrate any third party AI
 * XMPP support for notifications about new chats. (IPhone, IPad, Android, Blackberry, GTalk etc...)
 * Chrome extension
 * Repeatable sound notifications
 * Work hours
 * See what user see with screenshot feature
 * Drag & Drop widgets, minimize/maximize widgets
 * Multiple chats same time
 * See what users are typing before they send a message
 * Multiple operators
 * Send delayed canned messages as it was real user typing
 * Chats archive
 * Priority queue
 * Chats statistic generation, top chats
 * Resume chat after user closed chat
 * All chats in single window with tabs interface, tabs are remembered before they are closed
 * Chat transcript print
 * Chat transcript send by mail
 * Site widget
 * Page embed mode for live support script or widget mode, or standard mode.
 * Multilanguage
 * Chats transfering
 * Departments
 * Files upload
 * Chat search
 * Automatic transfers between departments
 * Option to generate JS for different departments
 * Option to prefill form fields. 
 * Option to add custom form fields. It can be either user variables or hidden fields. Usefull if you are integrating with third party system and want to pass user_id for example.
 * Cronjobs
 * Callbacks
 * Closed chat callback
 * Unanswered chat callback
 * Asynchronous status loading, not blocking site javascript.
 * XML, JSON export module
 * Option to send transcript to users e-mail
 * SMTP support
 * HTTPS support
 * No third parties cookies dependency
 * Previous users chats
 * Online users tracking, including geo detection
 * GEO detection using three different sources
 * Option to configure start chat fields
 * Sounds on pending chats and new messages
 * Google chrome notifications on pending messages.
 * Browser title blinking then there is pending message.
 * Option to limit pro active chat invitation messages based on pending chats.
 * Option to configure frequency for pro active chat invitation message. You can set after how many hours for the same user invitation message should be shown again.
 * Users blocking
 * Top performance with enabled cache
 * Windows, Linux and Mac native applications.
 * Advanced embed code generation with numerous options of includable code.
 * Template override system
 * Module override system
 * Support for custom extensions
 * Changeable footer and header content
 * Option to send messges to anonymous site visitors,
 * Canned messages
 * Informing then operator or user is typing.
 * Option to see what user is typing before he sends a message
 * Canned messages for desktop client
 * Voting module
 * FAQ module
 * Online users map
 * Pro active chat invitatio
 * Remember me functionality
 * Total pageviews tracking
 * Total pageviews including previous visits tracking
 * Visits tracking, how many times user has been on your page.
 * Time spent on site
 * Auto responder
 * BB Code support. Links recognition. Smiles and few other hidden features :)
 * First user visit tracking
 * Option for customers mute sounds 
 * Option for operators mute messages sounds and new pending chat's sound.
 * Option to monitor online operators.
 * Option to have different pro active messages for different domains. This can be archieved using different identifiers.
 * Dekstop client supports HTTPS
 * Protection against spammers using advanced captcha technique without requiring users to enter any captcha code.
 * Option for operator set online or offline mode.
 * Desktop client for
  * Windows
  * Linux 
  * Mac
 * Flexible permission system:
  * Roles
  * Groups
  * Users

Forum:
http://forum.livehelperchat.com/
