# Upstream security sync

This fork branched from LiveHelperChat at commit `c2897bac` (2023-02-07). On 2026-11-24 the security fixes made upstream since then, up to `09745cb4` (2026-11-23), were reviewed and ported. Features were not merged.

Of 2,977 upstream commits, 69 security fixes were reviewed. 21 applied cleanly as cherry-picks, keeping the upstream author. 35 were ported by hand. 13 do not apply because the vulnerable code or feature is not in this fork. Each fix is a separate commit whose message names the upstream sha.

On 2026-12-08 the fixes of upstream releases 5.03 and 5.04, from `09745cb4` up to `d6cc41164` (2026-12-08, 49 commits), were reviewed the same way. Of 30 security-relevant commits, 8 applied as cherry-picks, 13 were ported by hand in 10 commits, and 9 do not apply or were deliberately left out. Those rows are marked "5.03/5.04" below.

On 2026-12-27 the security commits from `d6cc41164` up to `b40a67da0` (2026-12-26) were triaged from their diffs, and the ones reachable by a visitor, an integration or a logged-in operator were ported by hand. Those are listed under "After 5.04" below, with what was left out.

To find what is new upstream next time:

```
git remote add upstream https://github.com/LiveHelperChat/livehelperchat.git
git fetch upstream master
git log --since=2026-12-26 --format='%h %cs %s' upstream/master | grep -iE 'secur|xss|csrf|ssrf|inject|escap|sanitiz|redirect|permission|harden|🔒|🛡'
```

## Applied cleanly (cherry-picked)

| upstream | fix |
|---|---|
| 5027f412b, 8ef3c0c6c | escape department name and nick in transfer messages |
| f49766aa2 | reset force_logout on login flows |
| 1ed8de9df | visitor ids always longer than 20 characters |
| 01845dab5 | write access required for saving remarks |
| b10ded5a9 | forgot-password hashes expire after 15 minutes |
| 9e2780d7b | HMAC-SHA256 for password-update and cross-domain logout tokens |
| af97a930a | co-browse CSS proxy: SSRF and origin binding |
| 36932b7db | REST API user responses no longer include the password hash |
| 3263312bd, 576caeb22 | react-to-message: validate message, require write access |
| 83b08fb86 | login-by-token rejects blank or revoked tokens |
| 30a7992fa | cron.php only from the command line, no file inclusion |
| 0241a0008 | theme import and image upload cannot write arbitrary files |
| c44200578 | sessions and remember-me tokens invalidated on password change |
| b1023f232 | visitors cannot send `[html_snippet]` |
| ceb38c955 | HTML stripped from visitor messages |
| 1178bec7c | user CSV import limited to whitelisted fields |
| fcc05cec2 | REST API session tokens expire (30 days, `site.session_token_expire`) |
| 7af080847 | autologin honours back-office IP restrictions |
| d68cb4b55 | exception log only when `site.log_errors` is true |
| c9d382359 (5.03/5.04) | online visitor info, notices and operator uploads to a visitor follow department permissions |
| cfe82e49d (5.03/5.04) | `OnlineUser::hasAccessToOnlineVisitor()` with write/read-only department checks for visitor actions, notices and mass messages |
| 5d640c362 (5.03/5.04) | `[html]` rendered only for operators with the permission; CSRF and existence checks on mobile sessions and operator-to-operator chats; mobile session tokens no longer shown |
| e41abca18 (5.03/5.04) | nested `[html]` blocks parsed safely |
| 3f82c6349 (5.03/5.04) | offline messages only when "leave a message" is enabled for the department |
| 2b4f1f498 (5.03/5.04) | support group chat invite cancelling and operator search need membership or read access |
| 08385d682 (5.03/5.04) | visitor nick JSON-encoded with HEX flags in invitation scripts |
| 6aa0bfc72 (5.03/5.04) | co-browsing DOM data sanitised on the server and in the operator viewer |

## Ported by hand

| upstream | fix |
|---|---|
| 4dc3eae7b, 1e3786b42, 9674651c9 | SSRF: webhook file downloads and decode requests are limited to http(s), pinned to the resolved IP, and blocked from private and reserved ranges |
| f1ddb3e51, c7121946b | bot REST API action: opt-in `site.rest_api_limit` (`deny_local`, `allow_host`) |
| d151f8a00, 3d068e58b (footprint) | referrer, current page and footprint URLs: only http(s) is stored and linked |
| 016f48629, 677b4ebaf, 9568b2fcd, b38395046 + template sweep | XSS: escaping in templates, chat email, agent statistics and the dropdown plugin (including the shipped minified bundles) |
| 7a001f4d6 | REST API JSONP callback must be a JavaScript identifier |
| f21cfd5b4 | `[html]` stripped from incoming webhook payloads |
| d02df2733 | screenshot storage needs a valid chat hash and a real PNG |
| f4e0f202a, 1bf208a2f | chat list export needs `export_chats` and a CSRF token |
| cbe94b0c2, 7402ad50b | chat-changing actions need read and write access to the chat |
| 423843363 | archive, role and user endpoints validate ids (SQL identifier from URL) |
| cf572eaed | export API hash empty (export off) on new installs |
| 2ae1b6484 | private group chats are visible only to their members |
| b84f39436 | REST API permission checks on chat, file and operator endpoints; the inverted chat DELETE check is fixed |
| abb5e8f31 | login-as-user resets force_logout |
| ede3520db | constant-time password checks and forgot-password timing |
| 82ad20e6d | autologin: HMAC-SHA256, hash_equals, nonce, mandatory expiry |
| a00f4241f | template compilation cannot be injected through config or translation values |
| 3fd83d73a | single-setting endpoint limited to a whitelist |
| 3d068e58b | CSRF, access-control and open-redirect fixes across endpoints; safe Referer redirects |
| f51f62a9d | open redirects in login and autologin; collected form data is unserialised without objects |
| 83295e53f | REST API session tokens revoked on password change |
| 946477445 | `.htaccess` blocks private folders and passes the Authorization header |
| 04baca653 | unauthenticated `xml/userinfo` view removed |
| 10429f45f (5.03/5.04) | forwarded client IP honoured only from trusted proxies (`site.trusted_proxies`, `site.proxy_header`, `LHC_TRUSTED_PROXIES`); `system/autodbupdate` removed |
| 2d246ec73 (5.03/5.04) | read access checks for canned filter, chat files, archive view/list, survey, notifications and xml transfer accept |
| ab910656b (5.03/5.04) | `stripHtmlBBCode()` removes nested `[html]` / `[html_snippet]` from all visitor input |
| 37de3f0a0 (5.03/5.04) | `htmlbbcodeenabled` enforced on every operator message path (`hasHtmlBBCode()`), `!modal` URL validated, safer `[img]` and button BBCode |
| d058f6abb (5.03/5.04) | `[file]` / `[mailfile]` hashes checked with `hash_equals`, extension and type escaped |
| f394f3048 (5.03/5.04) | visitor nick only when the start chat settings show the name; encrypted `lhc.*` variables must decrypt |
| 5cc78ea50, b5a3de983, d35968ad8 (5.03/5.04) | Content-Security-Policy and nosniff for back office views (`site.csp`), violation reports in the audit log |
| 1f60fcc6c (5.03/5.04) | file extensions sanitised; downloads inline only for images, with nosniff |
| 7b02ec909 (5.03/5.04) | CSRF tokens on typing, transfer, button click, operator JS, uploads, group chat, login-as and several admin forms (shipped JS bundles patched) |
| 0ea855024, b48fa01b5 (5.03/5.04) | `File::hasAccessToFile()`; access checks on file edit/lists, chat history, quotes, saved views, support group chats and xml endpoints |

After 5.04 (up to `b40a67da0`):

| upstream | fix |
|---|---|
| 085bd7dbe, 2afdc0579 | chat hash, visitor id and file hash comparisons are type safe (`erLhcoreClassChat::safeHashEquals()`). JSON `true` equals any non-empty string with `==`; the paid chat check accepted it |
| 7ce54efca | chat variables change only with the chat hash, never with the visitor id alone (`updatejsvars`, and the fork's `refreshcustomfields` and `updateattribute`) |
| 707493b81 | a new widget chat no longer takes over an older chat found by visitor id; only invitations offered to that visitor are shown |
| fork only | `file/fileoptions` returned the hash of any chat for its number, without a login. It now needs the hash |
| 085bd7dbe | incoming webhook conditions and bot button values are compared as strings; an empty webhook identifier never matches; webhook visitor ids are signed instead of derivable |
| 98f6ff6b5 | the payload of a message button cannot lead an operator's click to another back office URL |
| 8a835f284, d481d04c9 | public forms: values from the request are never evaluated as AngularJS expressions |
| 2e543ed03, e014ef20b | file names are cleaned when stored and escaped in inline handlers; messages are escaped in HTML transcripts |
| bbfdf7069, cf495faad, c37d7ec19 | REST API and back office: changing accounts, departments, files, surveys and operator statistics follows the permissions of the back office forms |
| a5481d2dc | SSRF: a visitor's browser push subscription is accepted and used only if it points to a push service of the browsers |
| 6dbd868ce, 8834c2f11 (search links) | the unanswered chat cron job waits the configured time (typo made it act at once); typed checks of visitor messages; array values in search links are encoded |
| fork only | the legacy XML API login uses the login lock, the failed login log and account disabling |
| 4ea13a613 | malformed module names answer 404 instead of being cleaned into a valid one; a public URL cannot be switched to the back office with `switchLang` |

## Not applicable to this fork

The vulnerable code is in modules or features this fork does not have: mail conversations, department aliases, the webhook dispatcher, the demo view, private forms, exclude permissions, the department edit endpoints, the image-zoom branch, and REST API audit logging. The commits are 0fb7c0615, 42f720cd9, 614eaabed, d0b4dd0b3, e198fe253, 51c52fd30, 6e5cee851, c2b76e756, 19022a61e, cb0778f73, 224b7d9d6, 420089e68, fada1464f, 992b7383a, a9e977699 and e43047f96. 83f5312bd (activity-tracking opt-out) and fc57cfd21 (CAPTCHA refactor) are features, not fixes.

5.03/5.04:

- 039ec8676 (reuse validated URL parts in curl): the fork's `executeRequest()` already pins the validated IP for the request and every redirect.
- b2e71d8b0 (trust forwarded headers from any peer when `trusted_proxies` is empty): deliberately not applied. With an empty list only loopback and private peers are trusted, which covers the bundled Caddy proxy; a proxy with a public address must be listed.
- 93b3e78e1, and the mail parts of 2d246ec73, 1f60fcc6c, 7b02ec909 and 0ea855024: mail conversations are not in this fork.
- 6ae64ca04: only the 5.03 version bump; its hardening is in the commits above.
- 1b850c377 (`restapi/ip` endpoint), 88000161c (removal of co-browsing, chatbox, FAQ, questionary and browse offer modules), 075192303, ff351a546 (Jitsi) and the compiled Svelte/voice call bundles: features or refactors. The fork keeps those modules; co-browsing got 6aa0bfc72.
- 7b02ec909 for `chat/adminchat`, `chat/setsubstatus` and the Agora voice call endpoint `voicevideo/joinop`: protected differently. Upstream makes its rebuilt JavaScript send the CSRF token on these GET requests; the fork's compiled bundles do not, so the endpoints refuse cross-site requests using Fetch Metadata (`Sec-Fetch-Site`, falling back to the Origin and Referer hosts; `erLhcoreClassUserUtils::denyCrossSiteRequest()`). Voice call actions also need write access to the chat.

After 5.04:

- 354102d31 (encrypted widget arguments): a feature. 4860ac492: the fork has no visitor block check in webhooks.
- The content security report parser of 2e543ed03 and the REST `isonlinedepartment` scope of 1606d7814 were not ported.
- 54a04918e, b40a67da0: only the autologin example in `doc/`; the fork's own link format is described above.
- 5846e8f5f (`strict_url`): an opt-in setting. Rules in a web server that match the path (for example an IP limit on `/site_admin`) can be bypassed with `/x/index.php/site_admin`; use the back office's own IP and permission settings instead.
- 847ef42c4 (option to require authenticated encryption for custom fields), 8834c2f11 and fd84a9733 (per-directive report-only CSP, `img-src`): options, not ported.
- 6dbd868ce: the re-check of chats closed by the automatic closing cron job was not ported.

Missed in the first sync and ported afterwards: upstream 6c3231e70 and cd2004d63 (March 2026).
- Uploads (visitor, operator, REST API and messaging channels) are checked by their content with `finfo`. The stored type is the detected one, never the uploader's Content-Type. Image extensions must contain that image. Pages, scripts and programs (HTML, PHP, JavaScript, executables) are only accepted under their own extension, and only if the administrator allows it.
- Upstream compares against a fixed extension map, which would refuse `.docx`/`.xlsx` and other formats the map does not list; the fork's check does not.
- The download-side check of cd2004d63 is covered by the 1f60fcc6c port: only images are shown inline, always with `nosniff`.
- Stored settings, chat variables, start-chat settings, event tracking data and department notification options are unserialised without objects (`allowed_classes => false`).

## Changes admins and integrators will notice

- **Autologin links** built outside the app must use `hash_hmac('sha256', implode(',', $data), $secret)` and include an expiry `t`. Old SHA-1 links stop working.
- **REST API session tokens** expire after 30 days and are revoked when the password changes. The mobile app has to log in again.
- **REST API chat and file updates** accept only whitelisted fields. Changing a chat's department or owner needs `lhchat/modifychatcore`.
- **Operators with read-only department access** can no longer close, transfer or otherwise change those chats.
- **Incoming webhooks** no longer download media from localhost or private networks.
- **Client IP behind a proxy** (5.03/5.04): with `proxy_mode` on, `X-Forwarded-For` is only read when the request comes from a trusted proxy. By default those are loopback and private addresses (the bundled Caddy, a proxy on the Docker network or the same host). A proxy with a public address (Cloudflare, a cloud load balancer) must be listed in `site.trusted_proxies` / `LHC_TRUSTED_PROXIES`, otherwise every visitor gets the proxy's IP. `CF-Connecting-IP` is no longer read automatically: set `site.proxy_header` / `LHC_PROXY_HEADER` to `HTTP_CF_CONNECTING_IP`. `system/autodbupdate` (which applied upstream's database structure from GitHub) and the `update_ip` setting are gone; use the back office database update page.
- **Content-Security-Policy** (5.03/5.04): permission-protected back office pages send an enforcing policy. External scripts other than Google Maps, browser connections to other hosts (for example a NodeJS helper on another host or port) and forms posting elsewhere are blocked until added to `site.csp`. Set `LHC_CSP_REPORT_ONLY=1` or `site.csp.report_only` to only collect reports (audit log, category "csp"), or `site.csp.enabled` to false.
- **Offline messages** (5.03/5.04): the new widget accepts offline messages only when "Enable leave a message functionality automatically if there are no online operators" is set in the start chat settings for the department. The `leaveamessage` embed option alone no longer enables the form.
- **Visitor names** (5.03/5.04): names passed in `onattr`/`prefill` or the chat URL are ignored when the start chat settings hide the name field, and a remembered name is reused only with `remember_username`.
- **[html] in operator content** (5.03/5.04): operators without "Allow operator to use [html] bbcode" can no longer save canned messages, invitations, mass messages, message edits or remarks containing `[html]` / `[html_snippet]`.
- **Uploaded files** (5.03/5.04): only images open inline; other files always download. Allowed file type settings accept letters, digits and `|` only.
- **Integrations calling back office URLs** (5.03/5.04): `chat/operatortyping`, `chat/accepttransfer`, `chat/abstractclick`, `chat/loadoperatorjs`, `file/uploadfileadmin`, `file/uploadfileadminonlineuser`, `groupchat/loadgroupchat` and `user/loginas` need the CSRF token (header `X-CSRFToken` or `(csfr)/` URL parameter). Custom scripts or extensions that call them must send it.
- **REST API accounts** (after 5.04): `PUT restapi/user/<own id>` needs the same `lhuser` permissions as the account page. Editing or deleting another user also needs access to that user's groups, and assigning departments needs the `assign_*` / `edit_all_departments` permissions, also for new users.
- **REST API departments and statistics** (after 5.04): without `lhdepartment/manageall` only assigned departments are listed and editable; agent statistics show only operators the user may see. A department with chats can no longer be deleted.
- **Autologin** (after 5.04): the default secret `please_change_me` and secrets shorter than 10 characters no longer work.
- **Chat variables** (after 5.04): custom integrations calling `chat/updatejsvars` with only a visitor id no longer change the chat; add the chat hash.
- **Operator role of new CLI and Docker installs**: now has the same permissions as with the web installer (own name, password, photo, nickname, job title, previous messages, canned message explorer, theme and bot use). Existing installs: add them under Roles if operators cannot change their password.
- **Browser push** (after 5.04): only Google, Mozilla, Apple and Microsoft push services are accepted. Others can be added as `site.push_hosts` in `settings/settings.ini.php`.
- **Webhook conditions** (after 5.04): `attr=1` no longer matches a JSON `true`; write `attr=true`.
- **Direct HTTP access** to `settings/`, `cache/`, `var/` (non-static files), `lib/`, `doc/` and similar folders returns 403.
