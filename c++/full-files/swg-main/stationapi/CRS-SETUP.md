# CRS support tickets

## WordPress

Install the updated swg-auth plugin. The first WordPress request creates a private database table with the site prefix and the suffix swg_crs. Existing SWG Auth PostgreSQL settings and linked Station IDs are required. Players use /swg-support/ or the [swg_support] shortcode. If you already have a page with that slug, add the shortcode there. Exclude ticket pages from shared page caches.

Administrators use SWG Auth → Support tickets. Staff with the swg_support_agent capability can use Dashboard → Support tickets. Grant this capability only to support staff. A player chooses one enabled character. Offline means that specific character is offline, including when a different character on the same account is playing.

Generate a private key with openssl rand -hex 32. In wp-config.php before WordPress loads, set the following with that value.

```php
define( 'SWG_CRS_KEY', 'replace-with-your-generated-64-hex-character-key' );
```

## StationChat host

Use a staging galaxy first. Back up existing source, StationChat configuration and database. Merge the stationapi directory into swg-main/stationapi. The changed C++ files are src/stationapi/Node.hpp, src/stationchat/GatewayNode.cpp and src/stationchat/SupportQueue.hpp. From swg-main use the existing build environment and these commands to build the executable without copying sample databases or configuration.

```sh
ant prepare_chat
cmake -S stationapi -B stationapi/build -DCMAKE_RUNTIME_OUTPUT_DIRECTORY="$PWD/chat"
cmake --build stationapi/build --target stationchat
```

Create a private local spool as the StationChat service user.

```sh
install -d -m 700 "$HOME/.swg-crs"
export SWG_CRS_DIR="$HOME/.swg-crs"
```

Set SWG_CRS_DIR to this absolute path in the StationChat service environment and restart the rebuilt StationChat. Use one gateway and one relay per spool. Start the relay separately under the same OS account with PHP CLI 7.4+ and HTTPS streams enabled. Keep the key in a private service environment file. The relay alone needs the WordPress key. Set the URL to your actual WordPress REST route. Map PostgreSQL cluster IDs to exact ChatServer cluster names, preserving case.

```sh
export SWG_CRS_DIR="$HOME/.swg-crs"
export SWG_CRS_URL='https://your-site.example/wp-json/swg-crs/v1/dispatch'
export SWG_CRS_CLUSTERS='{"1":"YourGalaxy"}'
export SWG_CRS_KEY='replace-with-the-same-generated-key'
php stationapi/crs-relay.php
```

Keep the relay running under a service manager. It makes outbound HTTPS requests every three seconds. No public endpoint on StationChat is needed. Do not put the spool under a website directory.

## Check delivery

1. Log the chosen character in at least once so StationChat has its avatar. Open a ticket on the website. Reply from the agent screen. Refresh to check for chat_sent and look for a personal SYSTEM message starting with [CRS #ticket-number]. This status records submission to StationChat, not a read receipt.
2. Log out the character, wait for StationChat to process logout, and reply again. Check for offline_mail and confirm the character receives one mail on login from CRS with subject "CRS tick upadate" and body "CRS have tryed contacting you but you were off line please update your ticket when your read". The full agent reply remains visible on the ticket.
3. A player can update the ticket when ready. Agents can close and reopen tickets. Closing does not cancel an already queued reply.

## Troubleshooting

- queued means the relay has not claimed the reply. Check the relay console, TLS, REST URL and key.
- dispatch means claimed. Check the spool and relay logs. A ready file waits for the gateway. A result file waits for WordPress acknowledgement. A stale active file without a receipt, or a lost HTTP response, requires manual reconciliation. Do not replay an uncertain delivery. There is no automatic resend after a claim.
- unverified means PostgreSQL could not confirm the linked account and character. Check pdo_pgsql, enabled state, name and object ID.
- unavailable means missing cluster mapping, disconnected gateway or absent SYSTEM avatar. no_avatar indicates an unknown character or Station ID mismatch. ignored means StationChat blocked the sender. failed indicates processing or storage failure. These states do not send fallback mail. Resolve the issue before posting another reply.

Ticket text is retained in WordPress. The relay temporarily stores the pending message locally. For rollback stop the relay, restore the prior gateway and plugin, and preserve the ticket table for review.
