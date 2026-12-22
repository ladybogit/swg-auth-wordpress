# LoginServer duplicate validation

The warning `Validating an already valid client in onValidateClient()` meant the Station ID already had a login connection. The old handler continued and ignored a failed map insertion. A later disconnect could remove the other client's mapping.

The fix keeps the original connection. It ignores repeated login packets on that connection and asks a second client to retry after the original disconnects. Only the owner can remove the mapping.

## Install on openSUSE

Back up the existing LoginServer binary and local edits. Set `FULL` to the absolute path of the Linux share containing this file. From the source checkout, use the patch to preserve local changes.

    cd ~/swg-main/src
    git apply --check "$FULL/login-connection-owner.patch" &&
    git apply "$FULL/login-connection-owner.patch"

If the check fails, compare the two full files under `swg-main/src/engine/server/application/LoginServer/src/shared/` with your checkout. Merge only the relevant changes in `ClientConnection.cpp` and `LoginServer.cpp`. Do not install both the full files and the patch.

Rebuild LoginServer using your usual server build and deploy the new executable to `~/swg-main/exe/linux/bin/LoginServer`. During maintenance, if your installation uses the managed login service, run

    systemctl --user restart swg-login.service
    systemctl --user status swg-login.service --no-pager

## Verify

Sign in with a test account and remain on character selection. A second client using the same account should receive a retry message. The first client should still see its characters. Close the first client, allow the login connection to close, then try again. Check only new log entries because previous warnings remain in the alert history.
