package BossHDL;

import client.Player;
import core.Manager;
import core.Util;
import java.io.IOException;
import java.util.ArrayList;
import java.util.concurrent.CopyOnWriteArrayList;
import map.LeaveItemMap;
import map.Mob_in_map;
import template.Mob;
import map.Map;

/**
 *
 * @author chien
 */
public class BossManager {
    public static int spawnConfigVersion() { return 1; }
    public static int bossControlsVersion() { return 1; }
    public static final CopyOnWriteArrayList<Mob_in_map> entrys = new CopyOnWriteArrayList<>();
    
    private static byte GetIdMap(int idboss){
        switch (idboss) {
            //case = mod - Return = map
            // boss 135
//            case 194: return  0;
//            case 196: return  0;
//            case 197: return  0;
////            case 186: return  3;
////            case 187: return  3;
//            case 188: return  3;
//            case 189: return  3;
//            case 190: return  3;
//            case 191: return  3;
//            case 192: return  3;
//            case 193: return  3;
            //
            case 103: return  7;
            case 104: return 15;
            case 101: return 25;
            case 84: return 37;
            case 105: return 45;
            
            case 83: return  51;
            case 106: return 62;
            case 149: return 76;
            case 155: return 79;
            case 174: return 0;
            case 173: return 3;
            case 195: return 3;
            case 196: return 3;
            case 197: return 3;
            case 186: return 0;
            case 187: return 3;
            case 188: return 0;
            case 178: return 36;
            default:
                throw new AssertionError();
        }
    }
    private static short[] GetSite(int idboss){
        switch (idboss) {
            //mod + vị trí
            // boss 135
//            case 194: return  new short[]{244,192};
//            case 196: return  new short[]{706,468};
//            case 197: return  new short[]{680,184};
//            case 188: return  new short[]{ 514,712};
//            case 189: return new short[]{ 618,896};
//            case 190: return new short[]{ 218,896};
//            case 191: return new short[]{ 466,440};
//            case 192: return new short[]{ 456,208};
//            case 193: return new short[]{ 202,424};
            //
            case 103: return  new short[]{432,512};
            case 104: return new short[]{ 530,213};
            case 101: return new short[]{ 204,284};
            case 84: return new short[]{ 160,224};
            case 105: return new short[]{ 816,1064};
            
            case 83: return  new short[]{ 320,1520};
            case 106: return new short[]{ 468,498};
            case 149: return new short[]{ 204,762};
            case 155: return new short[]{ 534,732};
            case 174: return new short[]{ 672,204};
            case 173: return new short[]{ 598,520};
            case 195: return new short[]{ 184,414};
            case 196: return new short[]{ 450,192};
            case 197: return new short[]{ 616,871};
            case 186: return new short[]{ 246,198};
            case 187: return new short[]{ 205,888};
            case 188: return new short[]{ 720,486};
            case 178: return new short[]{ 450,384};
            default:
                throw new AssertionError();
        }
    }
    public static void init(){
        int idx = 10_000;
        int[] ids = new int[]{101 , 84 , 83 ,103 ,104 ,105 , 106, 149 , 155, 174, 173, 195, 196, 197, 186, 187, 188,178};
        for(int id : ids){
            for(int i=0; i<5;i++){
//                if(id == 174){
//                    if(i == 1 || i == 4 || Manager.gI().event != 2) continue;
//                }
                if(id == 178){
                    if(i == 1 || i == 4) continue;
                }
                Mob m = Mob.entrys.get(id);
                Mob_in_map temp = new Mob_in_map();
                temp.template = m;
                temp.x = GetSite(id)[0];
                temp.y = GetSite(id)[1];
                temp.level = id == 178 ? 150 : (id == 101 ? 90 : m.level);
                temp.Set_isBoss(true);
                temp.hp = temp.Set_hpMax(id == 178? (600_000_000 + (i*200_000_000)) : m.hpmax );
                if(id == 178)
                    temp.timeBossRecive = 1000 * 60 * 60 * 6;
                else
                    temp.timeBossRecive = 1000 * 60 * 60 * 6;
                temp.map_id = GetIdMap(id);
                temp.zone_id = (byte)i;
                temp.index = idx++;
                entrys.add(temp);
                //map[i].Boss_entrys.add(temp);
            }
        }

		// Mỗi khu thường của map Chiến trường có một Xà Nữ ở giữa map.
		// Các bản sao này dùng chung bảng rơi đồ boss ID 101 với Xà Nữ Rừng Chết.
		Map[] battlefieldMaps = Map.get_map_by_id(61);
		if (battlefieldMaps != null && battlefieldMaps.length > 0) {
			Mob xaNuTemplate = Mob.entrys.get(101);
			int regularZones = battlefieldMaps[0].maxzone;
			for (int zone = 0; zone < regularZones; zone++) {
				Mob_in_map xaNu = new Mob_in_map();
				xaNu.template = xaNuTemplate;
				xaNu.x = 528;
				xaNu.y = 504;
				xaNu.level = 90;
				xaNu.Set_isBoss(true);
				xaNu.Set_hpMax(xaNuTemplate.hpmax);
				xaNu.hp = xaNu.get_HpMax();
				xaNu.timeBossRecive = 5 * 60 * 1000;
				xaNu.map_id = 61;
				xaNu.zone_id = (byte) zone;
				xaNu.index = idx++;
				xaNu.map = battlefieldMaps[zone];
				xaNu.MainEff = new ArrayList<>();
				entrys.add(xaNu);
			}
		}
        try { BossSpawnConfig.initialize(); }
        catch (IOException e) { throw new IllegalStateException("Chưa nạp được cấu hình tỷ lệ boss",e); }
    }
    
    public static synchronized String GetInfoBoss(int idMob) {
        StringBuilder info = new StringBuilder();
        int previousMap = -1;
        long now = System.currentTimeMillis();
        for (Mob_in_map mob : entrys) {
            if (mob.template.mob_id != idMob) continue;
            Map[] zones = Map.get_map_by_id(mob.map_id);
            if (zones == null) continue;
            if (previousMap != mob.map_id) {
                if (info.length() > 0) info.append("\n");
                info.append("Map: ").append(zones[0].name); previousMap = mob.map_id;
            }
            info.append("\nKhu: ").append(mob.zone_id + 1).append(BossSpawnConfig.describe(mob,now));
        }
        return info.length() == 0 ? null : info.toString();
    }

    public static synchronized void Update(){
        try{
            long time = System.currentTimeMillis();
            for(Mob_in_map mob : entrys){
                if((!mob.is_boss_active || mob.isDie) && time > mob.time_back){
                    Map[] map = Map.get_map_by_id(mob.map_id);
                    if(map == null || mob.zone_id < 0 || map.length <= mob.zone_id)continue;
                    if (!BossSpawnConfig.allowSpawn(mob,time)) continue;
                    if (!BossSpawnConfig.prepareSpawn(mob)) continue;
                    mob.isDie = false;
                    mob.is_boss_active =true;
                    mob.hp = mob.get_HpMax();
                    if(map[mob.zone_id].Boss_entrys.contains(mob))
                        map[mob.zone_id].Boss_entrys.remove(mob);
                    map[mob.zone_id].Boss_entrys.add(mob);
                    //Manager.gI().chatKTGprocess(""+mob.template.name+" đã xuất hiện tại "+map[mob.zone_id].name);
                    //System.out.println("Boss "+mob.template.name+" Acctive "+map[mob.zone_id].name+ " khu "+(mob.zone_id+1));
                }
            }
        }catch(Exception e){e.printStackTrace();}
    }
    
    
    
    
    public static void DropItemBossEvent(Map map, Mob_in_map mob, Player p)throws IOException{
        if(Manager.gI().event == 2){
            int[] it4 = new int[]{48,49,50,51,52,5,26,131,132,24,10};
            int[] it7 = new int[]{346,349,33,34,12,13};
            
            for(int i=0; i< 15; i++){
                LeaveItemMap.leave_vang(map,mob, -1);
            }
            for(int i=0; i<40; i++){
                int ran = Util.random(100);
                if(ran < 10)
                    LeaveItemMap.leave_item_by_type7(map, (short)Util.random(it7),p, mob.index, p.index);
                if(ran < 40)
                    LeaveItemMap.leave_item_by_type4(map, (short)Util.random(it4),p, mob.index, -1);
                else
                    LeaveItemMap.leave_item_by_type7(map, (short)Util.random(417,464),p, mob.index, -1);
            }
        }
    }
    
    
    
}
