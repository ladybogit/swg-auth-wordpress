# SWG-Source C++ Reference Files

The staged files in this directory are exact unmodified copies from pinned SWG-Source commit:

`026b18068a361ba4c968db5f3d3211dcb3a49bde`

The previous experimental external-auth/token patches were removed because they changed the LoginServer account-token layout and can prevent the ConnectionServer from validating or sending clients to planets.

Do not reapply those removed patches.

## Account-bits HTTP bridge

The safe per-account implementation is `swg-auth-account-bits.patch`. It does not alter the LoginServer token layout.

It adds:

- `accountBitsURL` and `accountBitsSecretKey` to `ConnectionServer`
- A JSON POST from `ConnectionServer::ClientConnection` using the Station ID
- Per-account `gameBits`, `subscriptionBits`, entitlement, and buddy-point values
- Fallback to `defaultGameFeatures`, `defaultSubscriptionFeatures`, and `fakeBuddyPoints`

Generated server config keys:

```ini
[ConnectionServer]
accountBitsURL=https://your-wordpress-site/?action=swg-auth-account-bits
accountBitsSecretKey=your-secret
```

Apply only to the pinned source checkout:

```bash
git apply /absolute/path/to/swg-auth-wordpress/c++/swg-auth-account-bits.patch
```

The same three complete source files are staged under `c++/full-files/` and can be copied with:

```powershell
.\apply-swg-auth-account-bits.ps1 -SwgSource "C:\path\to\SWG-Source"
```

## Session API integration

The pinned SWG-Source build already has a Session API client. Use that path for per-account game/subscription features:

1. Enable `validateStationKey`.
2. Set `sessionServers` to the space-separated binary Session API server list.
3. Set `sessionType=7` for `SESSION_TYPE_STARWARS` unless the Session API defines another type.
4. Set `doSessionLogin` and `doConsumption` as needed.
5. Set `sessionURL` only if your build/version exposes it for HTTP service configuration.
6. Use the Session API `apiSubscription::GetGameFeatures()` and `GetSubscriptionFeatures()` values.
7. The server callbacks propagate those values through `OnSessionValidate()` to `onValidateClient()` and onward to `NewClient`.

WordPress cannot replace the proprietary binary Session API protocol. A compatible Session API server or platform service must provide live account and subscription data.

## Exact unmodified source files

```text
c++/full-files/engine/server/application/LoginServer/src/shared/ClientConnection.cpp
c++/full-files/engine/server/application/LoginServer/src/shared/ClientConnection.h
c++/full-files/engine/server/application/LoginServer/src/shared/LoginServer.cpp
c++/full-files/engine/server/application/LoginServer/src/shared/LoginServer.h
c++/full-files/engine/server/application/ConnectionServer/src/shared/ClientConnection.cpp
c++/full-files/engine/server/application/ConnectionServer/src/shared/ClientConnection.h
c++/full-files/engine/server/application/ConnectionServer/src/shared/ConnectionServer.cpp
c++/full-files/engine/server/application/ConnectionServer/src/shared/ConnectionServer.h
c++/full-files/engine/server/application/ConnectionServer/src/shared/ConfigConnectionServer.h
c++/full-files/engine/server/application/ConnectionServer/src/shared/ConfigConnectionServer.cpp
```

## Roll back a live server checkout

If the experimental patch was copied into a SWG-Source checkout, run:

```powershell
.\restore-swg-auth-patch.ps1 -SwgSource "C:\path\to\SWG-Source"
```

This backs up the live modified files and restores the exact pinned originals listed above. Rebuild the LoginServer and ConnectionServer after rollback, then restart them.
