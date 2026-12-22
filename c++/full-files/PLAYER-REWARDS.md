# Nested player rewards

## Admin rewards on the administrator's own account

The optional server setting in `own-account-rewards.cfg` allows a direct admin login to claim eligible veteran rewards for a character with the same nonzero Station ID. Sessions that started as cross-account logins remain ineligible, even if the monitoring flag later changes. Admin monitoring, account permissions, secure login and the separate TCG announcements are unchanged. The admin indicator may still appear.

1. Back up local edits. The four C++ files are based on [SWG-Source/src revision 8311fc5](https://github.com/SWG-Source/src/tree/8311fc56061e43193dfe051e7cd957eee6d6dc1c). To preserve local changes, set `FULL` to the absolute Linux path of the shared full-files directory and run these commands from the game source checkout. Stop if the check fails and review the differences.

       cd ~/swg-main/src
       git apply --check -p2 "$FULL/own-account-rewards.patch"
       git apply -p2 "$FULL/own-account-rewards.patch"

   Alternatively, merge the full versions of `Client.cpp`, `Client.h`, `VeteranRewardManager.cpp` and `ScriptMethodsVeteran.cpp` from the matching paths in `swg-main/src/engine/server/library`. Use only one installation method.
2. Clean rebuild the game server and its dependent libraries, including serverGame and serverScript. The Client class layout changed. Deploy matching binaries together.
3. Add the contents of `own-account-rewards.cfg` to the active `~/swg-main/exe/linux/localOptions.cfg`. If a GameServer section exists, put the setting in that section. The default is false.
4. For updated empty-claim diagnostics, merge the main `swg-main/dsrc/sku.0/sys.server/compiled/game/script/player/veteran_rewards.java` and run `ant compile_java` from `~/swg-main`. This Java change alone does not change eligibility.
5. Restart the affected game processes during maintenance, sign directly into your own account and test `/claim`. Verify that claimed rewards stay consumed. The switch does not grant missing expansions or veteran days. Set the option to false and restart to disable it.

The nested menu uses categories from the [SWG Legends player reward guide](https://swglegends.com/wiki/index.php?title=Player_reward). Expansion rewards use the Account Flags column. Existing claims and category order are preserved.

## Expansion reward update

Use the files in `c++/full-files/swg-main`. Back up and replace both files at these relative paths on your game host.

- `dsrc/sku.0/sys.server/compiled/game/datatables/veteran_rewards/events.tab`
- `data/sku.0/sys.server/compiled/game/datatables/veteran_rewards/events.iff`

The second file is already compiled. Restart affected game servers during maintenance. Use the updated WordPress plugin with the ConnectionServer account-bits bridge enabled. Save expansion selections in Users → Edit User and sign back into the game. Previously empty preferences default to enabled. If the bridge falls back to server defaults, those game bits determine eligibility.

| Plugin expansion | Account Flags | Events |
| --- | ---: | --- |
| Jump to Lightspeed | 16 | 6moJTL |
| Rage of the Wookiees | 512 | ROWpreorder, ROWretail |
| Trials of Obi-Wan | 32768 | ToOWpreorder, ToOWretail |
| Complete Online Adventures | 524288 | COAretail |

The plugin supplies one ownership flag per expansion, so preorder and retail rewards share that flag. Verify with an unclaimed reward on a test account before and after disabling the corresponding expansion.

## Install on a server with the existing reward tables

For the optional nested menu, back up your current script and copy the following file from the full-files tree:

    ~/swg-main/dsrc/sku.0/sys.server/compiled/game/script/player/veteran_rewards.java

From the SWG-Source checkout, build the Java scripts:

    cd ~/swg-main
    ant compile_java

Deploy the compiled scripts using your normal rollout and restart the affected game processes during maintenance. If you use the logging launcher, avoid starting a second stack. No WordPress changes are required.

## Menu

Choose a category and press OK to open it. The count is the number of eligible reward events, not the number of individual items. Choose Back to return to the category menu. A reward with just one item follows the original direct claim flow when selected. Review the name before pressing OK. Reminders remain below the category list.

| Group | Configured events |
| --- | ---: |
| Publish / Chapter Gifts | 26 |
| SWG Anniversary Rewards | 19 |
| Core Game & Expansion Rewards | 10 |
| Fan Faire Rewards | 5 |
| Free Month & Loyalty Rewards | 8 |
| House Demolition Rewards | 1 |
| Veteran Rewards | 30 |
| Other Rewards | 1 |

The counts above describe the full 100-event table in this repository. Only available groups appear. New unclassified events fall back to Other Rewards. Publish / Chapter Gifts includes the Publish 25 Jedi items, Publish 27, Chapter 1 travel gifts, later chapters and game updates. The original labels, green highlighting and event information links are retained.

On a test player, check that opening a group and pressing Back does not issue a reward. Test an eligible single-item event and a multi-choice event, then reopen the menu and verify the remaining choices. To roll back the UI, restore the backed-up Java script and rebuild.
