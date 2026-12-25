#!/bin/bash
# Run from the SWGSource tree after compiling the server scripts.
set -eu
cd "$(dirname "$0")/.."
tmp=$(mktemp -d)
trap 'rm -f "$tmp/check.cpp" "$tmp/check" "$tmp/Scenes.java" "$tmp/Scenes.class"; rmdir "$tmp"' EXIT
p=src/engine/server/library/serverGame/src/shared/object/PlayerObject.cpp
{
cat <<'EOF'
#include <string>
#include <iostream>
#include <cassert>
using uint32=unsigned;
struct Client { unsigned bits; unsigned getGameFeatures() const { return bits; } };
struct CreatureObject { Client c; Client const *getClient() const { return &c; } };
struct Quest { std::string path; Quest const &getName() const { return *this; } std::string getString() const {return path;} };
EOF
sed -n '/uint32 requiredQuestFeatures(/,/^}/p' "$p" | sed '$d'
cat <<'EOF'
int main(){
  std::string path;
  unsigned count=0;
  while(std::getline(std::cin,path)){
    unsigned required=0;
    if(path.find("spacequest/")==0 && path.find("/npe_")==std::string::npos) required |= 16;
    if(path.find("/ep3_")!=std::string::npos) required |= 512;
    if(path.find("/som_")!=std::string::npos) required |= 32768;
    for(unsigned bits: {1u,17u,513u,529u,32769u,32785u,33281u,33297u,0xffffffffu}){
      CreatureObject player{{bits}};
      assert(meetsQuestFeatures(&player, Quest{path})==((bits&required)==required));
    }
    assert(meetsQuestFeatures(nullptr, Quest{path})==(required==0));
    count++;
  }
  assert(count>1000);
  std::cout<<count<<" quest paths passed\n";
}
EOF
} > "$tmp/check.cpp"
g++ -std=c++14 "$tmp/check.cpp" -o "$tmp/check"
strings data/sku.0/sys.shared/built/game/misc/quest_crc_string_table.iff | grep -oE '(spacequest|quest)/[a-zA-Z0-9_/]+' | "$tmp/check"
cat > "$tmp/Scenes.java" <<'EOF'
import script.library.expansion_access;
class Scenes {
    static void check(String scene, int expected) {
        if (expansion_access.requiredBits(scene)!=expected) throw new AssertionError(scene);
    }
    public static void main(String[] args) throws Exception {
        expansion_access.class.getDeclaredConstructor().newInstance();
        check("tatooine",0);
        check("dungeon1",0);
        check("space_npe_falcon",0);
        check("space_ord_mantell_2",0);
        check("space_tatooine",16);
        check("space_kashyyyk",528);
        check("kashyyyk_main",512);
        check("kashyyyk_pob_dungeons",512);
        check("mustafar",32768);
        check("space_mustafar",32784);
        System.out.println("Scene checks passed");
    }
}
EOF
cp_path="${1:-.}:data/sku.0/sys.server/compiled/game"
javac -cp "$cp_path" "$tmp/Scenes.java"
java -cp "$tmp:$cp_path" Scenes
