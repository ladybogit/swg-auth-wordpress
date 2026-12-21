# Nested player rewards

This update changes the player claim menu in script/player/veteran_rewards.java. It uses the categories in the [SWG Legends player reward guide](https://swglegends.com/wiki/index.php?title=Player_reward) as a reference. It does not change grant rules, reset claims, or change the numeric Category field in events.tab.

## Install on a server with the existing reward tables

Back up your current script. Extract player-rewards-nested.zip into a staging folder. Merge the included swg-main/dsrc tree into your server checkout. The only replacement is:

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
