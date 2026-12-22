# SkillManager warnings for valid titles

The server previously tried to load every ordinary player title as a skill before consulting the badge, collection, page and rank title tables. The Jedi badge `new_prof_jedi_master` is a valid collection title. Its corresponding skill is `class_forcesensitive_phase4_master`. Keep both IDs unchanged.

The fix checks the existing title tables before asking SkillManager. Unknown titles still trigger diagnostics. The patch changes only `PlayerObject::setTitle` and does not grant skills, badges or titles.

## Install

Set `FULL` to the absolute path of the shared `c++/full-files` directory. Back up local changes. In the Linux source checkout run

    cd ~/swg-main/src
    git apply --check "$FULL/skill-title-lookup.patch" &&
    git apply "$FULL/skill-title-lookup.patch"

If the check fails, compare the single changed function in `swg-main/src/engine/server/library/serverGame/src/shared/object/PlayerObject.cpp`. The full file is based on [SWG-Source/src 8311fc5](https://github.com/SWG-Source/src/blob/8311fc56061e43193dfe051e7cd957eee6d6dc1c/engine/server/library/serverGame/src/shared/object/PlayerObject.cpp). Use the patch or merge the function once.

Rebuild serverGame and relink the affected GameServer binaries. Deploy and restart the affected game processes during maintenance. No client, WordPress, Java or datatable changes are required.

## Verify

On a character that earned the Jedi master title, switch titles and reselect it. Check fresh log entries. Also try an earned skill title and a guild rank. If the warning persists, verify the deployed GameServer build and the active collection table before investigating another caller.

The isolated compiled test used the updated function and the upstream skills, collection, guild rank and citizen rank tables. It covered 516 non-skill title names, a real skill, an invalid title, clearing the title and synthetic page and citizen ranks. The live Linux build remains to be verified.
