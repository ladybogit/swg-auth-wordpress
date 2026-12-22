<?php
// Generate a standalone C++ fixture from the real title handler and SWG-Source tables.
// Pass a folder containing skills.tab, collection.tab, guild_rank.tab and citizen_rank.tab.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit(1);
$cpp=file_get_contents(__DIR__.'/../c++/full-files/swg-main/src/engine/server/library/serverGame/src/shared/object/PlayerObject.cpp');
if (!preg_match('/void PlayerObject::setTitle\(std::string const &title\).*?\n\}/s',$cpp,$method)) exit(2);
function rows($name) {
    global $argv;
    $lines=file($argv[1].'/'.$name.'.tab',FILE_IGNORE_NEW_LINES);
    $cols=explode("\t",array_shift($lines));
    array_shift($lines);
    foreach($lines as $line) {
        $cells=array_pad(explode("\t",$line),count($cols),'');
        yield array_combine($cols,array_slice($cells,0,count($cols)));
    }
}
$skills=[];
foreach(rows('skills') as $r){
    if (isset($skills[$r['NAME']])) throw new Exception('Duplicate skill '.$r['NAME']);
    $skills[$r['NAME']]=$r;
}
foreach($skills as $r)foreach(['PARENT','SKILLS_REQUIRED','PRECLUSION_SKILLS'] as $key)
    foreach(explode(',',$r[$key]) as $name)
        if(trim($name)!=='' && !isset($skills[trim($name)])) throw new Exception('Missing reference '.$name);
$titles=[];
foreach(['collection','guild_rank','citizen_rank'] as $table)foreach(rows($table) as $r){
    if($r['title']!=='1') continue;
    $type=$table==='collection'?($r['pageName']?'pageName':($r['collectionName']?'collectionName':'slotName')):$table;
    $titles[$r['rankName']??$r[$type]]=$type;
    foreach($r as $key=>$value)if(strpos($key,'alternateTitle')===0 && $value!=='')$titles[$value]=$type;
}
if (($titles['new_prof_jedi_master']??'')!=='slotName' || isset($skills['new_prof_jedi_master'])) exit(3);
echo <<<'CPP'
#include <cassert>
#include <iostream>
#include <map>
#include <string>
#include <utility>
using namespace std;
static int calls=0, warnings=0, marker=1;
static map<string,string> titles;
#define WARNING(condition, text) do {if(condition) ++warnings;} while(0)
struct PlayerObject {
    struct Title : string {using string::operator=; const string &get()const{return *this;}} m_skillTitle;
    bool isAuthoritative()const{return true;}
    pair<string,pair<bool,bool>> getCityGcwDefenderRegionInfo()const{return {};}
    pair<string,pair<bool,bool>> getGuildGcwDefenderRegionInfo()const{return {};}
    void setTitle(string const &title);
};
#define LOOKUP(name,kind) static int* name(string const &s){return titles.count(s)&&titles.at(s)==kind?&marker:nullptr;}
struct CollectionsDataTable {LOOKUP(isASlotTitle,"slotName") LOOKUP(isACollectionTitle,"collectionName") LOOKUP(isAPageTitle,"pageName")};
struct GuildRankDataTable {LOOKUP(isARankTitle,"guild_rank")};
struct CitizenRankDataTable {LOOKUP(isARankTitle,"citizen_rank")};
struct SkillManager {
    static SkillManager &getInstance(){static SkillManager manager;return manager;}
    int* getSkill(string const &s){++calls;return s=="class_forcesensitive_phase4_master"?&marker:nullptr;}
};
CPP;
echo "\n",$method[0],"\nint main(){\n";
foreach(array_diff_key($titles,$skills) as $name=>$type)echo 'titles[',json_encode($name),']="',$type,'";',"\n";
echo <<<'CPP'
    cout << titles.size() << " non-skill titles checked\n";
    titles["test_page"]="pageName";
    titles["test_citizen"]="citizen_rank";
    PlayerObject player;
    for(auto const &t:titles) {
        player.setTitle(t.first);
        assert(player.m_skillTitle.get()==t.first);
    }
    assert(!calls && !warnings);
    player.setTitle("class_forcesensitive_phase4_master");
    assert(calls==1 && !warnings);
    player.setTitle("unknown_title");
    assert(calls==2 && warnings==1 && player.m_skillTitle.get()=="class_forcesensitive_phase4_master");
    player.setTitle("");
    assert(player.m_skillTitle.empty());
}
CPP;
