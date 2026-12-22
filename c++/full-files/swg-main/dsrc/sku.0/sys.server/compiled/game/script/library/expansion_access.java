package script.library;

import script.base_class;
import script.obj_id;

public final class expansion_access
{
    // SWG's script_class_loader instantiates even static library classes.
    public expansion_access() {}

    public static int requiredBits(String scene)
    {
        if (scene == null) return 0;
        scene = scene.toLowerCase(java.util.Locale.ROOT);
        if (scene.startsWith("space_npe_falcon") || scene.startsWith("space_ord_mantell"))
            return 0;
        boolean space = scene.startsWith("space_");
        String planet = space ? scene.substring(6) : scene;
        int bits = space ? features.GAME_SPACE_EXPANSION_RETAIL : 0;
        if (planet.startsWith("kashyyyk")) bits |= features.GAME_EPISODE3_EXPANSION_RETAIL;
        if (planet.startsWith("mustafar")) bits |= features.GAME_TRIALS_OF_OBIWAN_RETAIL;
        return bits;
    }

    public static boolean allow(obj_id player, String scene)
    {
        int required = requiredBits(scene);
        if (required == 0) return true;
        int missing = required & ~base_class.getGameFeatureBits(player);
        if (missing == 0) return true;
        String title = (missing & features.GAME_SPACE_EXPANSION_RETAIL) != 0 ? "Jump to Lightspeed"
            : (missing & features.GAME_EPISODE3_EXPANSION_RETAIL) != 0 ? "Rage of the Wookiees"
            : "Trials of Obi-Wan";
        base_class.sendSystemMessage(player, "This destination requires " + title + ".", null);
        return false;
    }
}
