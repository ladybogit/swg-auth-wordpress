# Player reward restoration

Source list [SWG Legends Player reward, revision 67297](https://swglegends.com/wiki/index.php?title=Player_reward&oldid=67297).

Back up existing tables. Extract player-rewards-runtime.zip into the active swg-main directory, or copy the two supplied IFF files under swg-main/data/sku.0/sys.server/compiled/game/datatables/veteran_rewards. Restart all game server processes. The matching source files are under swg-main/dsrc. Merge any custom rows there and rebuild both tables before deployment if your server has custom rewards. No login or connection server replacement is needed.

Keep enableNewVeteranRewards enabled and veteranDebugTriggerAll disabled for normal eligibility. Test with a regular player login. Claim a new item, reconnect and verify it disappears for both that character and another character on the same account. Check the 3-month milestone remains age gated. Verify localized names and the inventory contents of the Trials of Obi-Wan bundle. To roll back, restore both previous IFFs and restart. Issued items and database claim records remain.

## Eligibility

The 30 veteran milestones are unchanged. All 18 original special events retain their IDs, item choices and account or character claim limits. Historical dates, account flags, exclusion masks and age requirements are cleared on those events. This also opens the original conversion, house packup and 2008 gathering events.

The 52 pr_ events each offer one account-wide claim. They include the Flash Speeder, wheel bike, nine first-year posters, Target Creature, Dianoga Dumpster, eight loyalty gifts, fifth and sixth anniversary items, four Elder Jedi items and publish gifts. Both pilot greeters and all three Chapter 1 posters have separate claims. The existing ToOWretail bundle grants the Lava Flea and bunker together.

These are open grants, including the Elder Jedi gear. Existing item use restrictions still apply. Remove unwanted pr_ event rows before building. Previous grants through other systems such as publish gifts do not consume these new IDs, so recipients can receive another copy. No old claim records are reset.

## Coverage gaps

No verified matches were added for Special Edition Goggles, the two 2010 Fan Faire gifts, the CU plaque, the NGE respec device and Favor of the Elders, the Publish 28 NPC respec, the three Update 16 ship paintings, Happy 5th Anniversary, Seven Years of Galaxies or the Legends holocrons. Seasonal vendors, buddy conversions, house demolition mechanics and the separate Legends veteran progression are outside these tables. The original FanFest 2006 and second anniversary choices remain mutually exclusive within each claim.

Static checks covered table widths, unique IDs, ID lengths, event references, added templates and static item keys. The supplied IFF files were generated with a custom DTII 0001 writer and independently decoded against every non-comment source cell. Client text and in-game delivery remain untested.

