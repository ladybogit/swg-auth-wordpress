#!/bin/bash
set -eu
src=${1:-"$(dirname "$0")/../c++/full-files/swg-main/dsrc/sku.0/sys.server/compiled/game/script/player/live_conversions.java"}
dir=$(mktemp -d)
trap 'rm -f "$dir/Weekly.java"; rmdir "$dir"' EXIT
cat > "$dir/Weekly.java" <<'JAVA'
import java.util.*;
import java.time.*;
class Weekly {
    static class obj_id {}
    static final obj_id player = new obj_id();
    static final Set<String> claimed = new HashSet<>();
    static final List<String> items = new ArrayList<>();
    static boolean enabled=true, fail=false;
    static int disabledWeek, time;
    static int getCalendarTime(){return time;}
    static String getConfigSetting(String section,String name){return "true";}
    static boolean hasObjVar(obj_id p,String key){return claimed.contains(key);}
    static void setObjVar(obj_id p,String key,int value){claimed.add(key);}
    static boolean isIdValid(obj_id id){return id!=null;}
    static void showLootBox(obj_id p,obj_id[] gifts){for(obj_id gift:gifts)assert gift!=null;}
    static obj_id createObjectInInventoryAllowOverload(String name,obj_id p){items.add(name);return p;}
    static class utils {
        static boolean checkConfigFlag(String section,String name){return enabled && !name.endsWith("Week"+disabledWeek);}
        static obj_id getInventoryContainer(obj_id p){return p;}
    }
    static class static_item {
        static obj_id createNewItemFunction(String name,obj_id inv){if(fail)return null;items.add(name);return inv;}
    }
JAVA
sed -n '/private static final String\[\] ESB_COSTUMES/,/^}/{ /^}/!p; }' "$src" >>"$dir/Weekly.java"
cat >> "$dir/Weekly.java" <<'JAVA'
    public static void main(String[] args) throws Exception {
        Weekly game = new Weekly();
        for(int year:new int[]{2027,2028}){
            for(LocalDate date=LocalDate.of(year,1,1);date.getYear()==year;date=date.plusDays(1)){
                int d=date.getDayOfMonth();
                int week=date.getMonthValue()!=5||d<4?0:d<11?1:d<18?2:d<25?3:4;
                assert esbWeek(date)==week;
                time=(int)date.atStartOfDay(ZoneOffset.UTC).toEpochSecond();
                game.handleEsbAnniversaryGifts(player);
                game.handleEsbAnniversaryGifts(player);
                assert items.size()==(year==2028||date.getMonthValue()>5||week==4?19:5*week);
            }
        }
        String[] names={"lando","han_solo","leia","luke"};
        for(int i=0;i<4;i++){
            assert items.get(5*i).endsWith("esb_week_"+(i+1)+".iff");
            assert items.get(5*i+1).equals("item_esb_"+names[i]+"_costume");
            for(int j=1;j<=(i==3?2:3);j++)
                assert items.get(5*i+1+j).equals("col_mail_opt_in_"+(i+1)+"_0"+j);
        }
        time=(int)Instant.parse("2027-05-11T00:00:00Z").getEpochSecond();
        items.clear();claimed.clear();claimed.add("publish_gifts.has_esb_rewards");
        game.handleEsbAnniversaryGifts(player);assert items.size()==3;
        items.clear();claimed.clear();claimed.add("publish_gifts.has_mail_opt_in_rewards");
        game.handleEsbAnniversaryGifts(player);assert items.size()==2;
        items.clear();claimed.clear();
        enabled=false;game.handleEsbAnniversaryGifts(player);enabled=true;
        disabledWeek=2;game.handleEsbAnniversaryGifts(player);disabledWeek=0;
        assert items.isEmpty();
        fail=true;game.handleEsbAnniversaryGifts(player);fail=false;
        game.handleEsbAnniversaryGifts(player);assert items.size()==5;
        System.out.println("ESB date, item, switch, legacy claim, duplicate and partial retry checks passed.");
    }
}
JAVA
java -ea "$dir/Weekly.java"
