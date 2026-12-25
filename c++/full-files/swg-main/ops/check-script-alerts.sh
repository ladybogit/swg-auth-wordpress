#!/bin/bash
# Run from the VM's swg-main directory after compiling the server scripts.
set -eu
cd "$(dirname "$0")/.."
src=dsrc/sku.0/sys.server/compiled/game
out=data/sku.0/sys.server/compiled/game
b=$(mktemp -d)
trap 'rm -rf -- "$b"' EXIT
# Exercise the installed SWG loader with standalone replacements for native calls.
mkdir -p "$b/test/script"
cat > "$b/test/script/base_class.java" <<'EOF'
package script;
public class base_class {
 public static String getConfigSetting(String section,String name){return "";}
 public static int getGameFeatureBits(obj_id player){return Integer.getInteger("bits",1);}
 public static void sendSystemMessage(obj_id player,String text,String oob){}
}
EOF
cat > "$b/test/script/script_entry.java" <<'EOF'
package script;
public class script_entry {public static String getScriptPath(){return System.getProperty("scripts");}}
EOF
cat > "$b/test/LoaderCheck.java" <<'EOF'
import script.*;
public class LoaderCheck {
 public static void main(String[] args) throws Exception {
  script_class_loader loader=script_class_loader.getClassLoader("script.library.expansion_access");
  if(loader==null || loader.getMyObject()==null)throw new AssertionError();
  java.lang.reflect.Method m=loader.getMyClass().getMethod("allow",obj_id.class,String.class);
  for(int bits:new int[]{1,17,513,529,32769,33297}){
   System.setProperty("bits",""+bits);
   String[] names={"tatooine","space_corellia","kashyyyk_main","space_kashyyyk","mustafar"};
   int[] masks={0,16,512,528,32768};
   for(int i=0;i<names.length;i++)
    if((boolean)m.invoke(null,null,names[i])!=((bits&masks[i])==masks[i]))throw new AssertionError();
  }
  System.out.println("SWG loader and 30 scene decisions passed");
 }
}
EOF
javac -cp "$out" -d "$b/test" "$b/test/script/"*.java "$b/test/LoaderCheck.java"
java -Dscripts="$PWD/$out/" -cp "$b/test:$out" LoaderCheck

# Compile the actual spawn validation methods against controlled geometry.
p=script/library/groundquests
{
cat <<'EOF'
class SpawnCheck {
 static class obj_id {}
 static class location {String area="kashyyyk_rryatt_trail";float x,y,z;}
 static class vector {float z; vector(float x,float y,float z){this.z=z;}}
 static class transform {vector rotateTranslate_p2l(vector v){return v;}}
 static boolean collision=false,floor=true;
 static String template="object/building/kashyyyk/poi_kash_rryatt_lvl2_bridge_s02.iff";
 static boolean getCollidesWithObject(location l,float r){return collision;}
 static obj_id[] getNonCreaturesInRange(location l,float r){return new obj_id[]{new obj_id()};}
 static String getTemplateName(obj_id o){return template;}
 static transform getTransform_o2w(obj_id o){return null;}
 static boolean isRelativePointOnSameFloorAsObject(obj_id p,float x,float z){return floor;}
 static boolean isValidInteriorLocation(location l){return false;}
 static location getLocation(obj_id o){return null;}
EOF
sed -n '/private static String questSpawnRejection(/,/public static location getRandom2DLocationInRing(/p' "$src/$p.java" |sed '$d'
cat <<'EOF'
 public static void main(String[] args) throws Exception {
  location a=new location(),b=new location();
  assert questSpawnRejection(null,a,b,true,false,true)==null;
  assert "building".equals(questSpawnRejection(null,a,b,true,false));
  b.x=1;assert "building".equals(questSpawnRejection(null,a,b,true,false,true));b.x=0;
  collision=true;assert "collision".equals(questSpawnRejection(null,a,b,true,false,true));collision=false;
  floor=false;assert "floor".equals(questSpawnRejection(null,a,b,true,false,true));floor=true;
  a.area="kashyyyk_main";assert "building".equals(questSpawnRejection(null,a,b,true,false,true));
  a.area=b.area;template="object/building/house.iff";assert "building".equals(questSpawnRejection(null,a,b,true,false,true));
  System.out.println("7 spawn checks passed");
 }
}
EOF
} > "$b/SpawnCheck.java"
javac "$b/SpawnCheck.java"
java -ea -cp "$b" SpawnCheck
