package core;

import client.Player;
import com.google.gson.*;
import template.*;
import java.sql.*;
import java.time.*;
import java.time.format.DateTimeFormatter;
import java.util.*;

/** Craft stages and inventory changes share durable SQL transactions. No client clock is trusted. */
public final class NpcCraftRuntime {
    private NpcCraftRuntime(){}
    public static int version(){return 2;}
    private record Job(String phase,long readyAt,long remaining,boolean ready,JsonObject receipt){}
    public static void decorate(Player p,String run,JsonObject out){
        try(Connection c=SQL.gI().getConnection()){
            Job job=job(c,p,run,false);out.addProperty("craft_phase",job==null?"gathering":job.phase);
            if(job!=null){out.add("craft_contributed",job.receipt.has("contributions")?job.receipt.get("contributions").deepCopy():new JsonObject());if(!job.phase.equals("contributing")){out.addProperty("craft_ready_at",job.readyAt);out.addProperty("craft_remaining",job.remaining);out.addProperty("craft_ready",job.ready);}}
        }catch(Exception e){out.addProperty("craft_phase","unavailable");System.err.println("NPC craft state: "+e.getClass().getSimpleName());}
    }
    public static String status(JsonObject q){
        String phase=q.has("craft_phase")?q.get("craft_phase").getAsString():"unavailable";
        return switch(phase){case "gathering"->"Đã nhận nhiệm vụ, chờ góp nguyên liệu";case "contributing"->"Đang góp nguyên liệu, chưa đủ để chế biến";case "product"->"Đã nhận thành phẩm, có thể đổi quà";case "cooking"->q.get("craft_ready").getAsBoolean()?"Đã chế biến xong, nhận thành phẩm":"Đang chế biến, còn "+time(q.get("craft_remaining").getAsLong());default->"Chưa đọc được trạng thái, hãy mở lại NPC";};
    }
    private static String time(long seconds){if(seconds<60)return seconds+" giây";long m=(seconds+59)/60;return m<60?m+" phút":m/60+" giờ "+m%60+" phút";}
    public static String details(JsonObject q){String s=status(q);if(q.has("craft_ready_at"))s+="\nHoàn tất lúc "+DateTimeFormatter.ofPattern("HH:mm:ss dd/MM/yyyy").withZone(ZoneId.of("Asia/Ho_Chi_Minh")).format(Instant.ofEpochSecond(q.get("craft_ready_at").getAsLong()))+" (giờ Việt Nam).";return s;}
    static void requireUnstarted(Connection c,Player p,String run)throws SQLException{require(job(c,p,run,true)==null,"Đã góp nguyên liệu hoặc đã chế biến. Hãy góp đủ, nhận thành phẩm và đổi quà; không hủy mẻ đã góp.");}
    public static void start(Player p,String run,int npc)throws Exception{change(p,run,npc,"start");}
    public static void receive(Player p,String run,int npc)throws Exception{change(p,run,npc,"receive");}
    public static void exchange(Player p,String run,int npc)throws Exception{change(p,run,npc,"exchange");}
    public static void contribute(Player p,String run,int npc,int row)throws Exception{change(p,run,npc,"contribute",row);}
    private static void change(Player p,String run,int npc,String action)throws Exception{change(p,run,npc,action,-1);}
    private static void change(Player p,String run,int npc,String action,int row)throws Exception{
        EquipmentGate.LOCK.readLock().lock();
        try{synchronized(p){
            require(NpcAdminRuntime.hubAction(p,npc,action.equals("exchange")?"exchange":"contribute"),"Đến gần NPC có đúng chức năng góp nguyên liệu/đổi quà.");
            Item3[] equipment=p.item.bag3.clone();List<Item47> stacks=new ArrayList<>();for(Item47 i:p.item.bag47)stacks.add(new Item47(i));
            long gold=p.get_vang(),gems=p.getNgocBalance(),coin=p.conn.coin;String notice;
            try(Connection c=SQL.gI().getConnection()){
                try{
                    engines(c);JsonObject d;
                    try(ResultSet r=NpcQuestRuntime.lockRun(c,p,run)){d=JsonParser.parseString(r.getString("definition_json")).getAsJsonObject();}
                    require(NpcQuestRecipe.eventFlow(d),"Nhiệm vụ này dùng cách hoàn tất thông thường.");NpcQuestRecipe.validate(d);
                    Job job=job(c,p,run,true);JsonObject receipt;
                    if(action.equals("contribute")){
                        require(job==null||job.phase.equals("contributing"),"Mẻ đã chế biến hoặc đã nhận thành phẩm; không góp thêm.");
                        receipt=job==null?new JsonObject():job.receipt.deepCopy();receipt.add("definition",d);receipt.addProperty("run_id",run);
                        JsonObject counts=receipt.has("contributions")?receipt.getAsJsonObject("contributions"):new JsonObject();int transferred=NpcQuestRecipe.contribute(d,stacks,counts,row);receipt.add("contributions",counts);
                        boolean complete=NpcQuestRecipe.contributedAll(d,counts);require(transferred>0||complete,"Không có nguyên liệu còn thiếu trong túi để góp.");
                        if(complete){NpcQuestRecipe.tools(d,stacks);require(gold>=NpcQuestRecipe.costGold(d)&&gems>=NpcQuestRecipe.costGems(d),"Chuẩn bị đủ vàng/ngọc phí và góp lại lần cuối. Lần góp này chưa bị trừ; phần đã góp trước vẫn giữ.");gold-=NpcQuestRecipe.costGold(d);gems-=NpcQuestRecipe.costGems(d);receipt.add("requirements",NpcQuestRecipe.receipt(d));}
                        try(PreparedStatement stmt=c.prepareStatement(job==null?"INSERT INTO web_npc_craft_jobs (run_id,player_id,phase,ready_at,receipt_json,created_at,updated_at) VALUES (?,?,?,TIMESTAMPADD(SECOND,?,CURRENT_TIMESTAMP),?,NOW(),NOW())":"UPDATE web_npc_craft_jobs SET phase=?,ready_at=TIMESTAMPADD(SECOND,?,CURRENT_TIMESTAMP),receipt_json=?,updated_at=NOW() WHERE run_id=? AND player_id=? AND phase='contributing'")){
                            String phase=complete?"cooking":"contributing";int seconds=complete?NpcQuestRecipe.cookSeconds(d):0;
                            if(job==null){stmt.setString(1,run);stmt.setInt(2,p.index);stmt.setString(3,phase);stmt.setInt(4,seconds);stmt.setString(5,receipt.toString());}
                            else{stmt.setString(1,phase);stmt.setInt(2,seconds);stmt.setString(3,receipt.toString());stmt.setString(4,run);stmt.setInt(5,p.index);}require(stmt.executeUpdate()==1,"Tiến độ góp nguyên liệu đã thay đổi.");
                        }
                        notice=complete?"Đã góp đủ nguyên liệu và trừ phí một lần. Tự động chế biến trong "+time(NpcQuestRecipe.cookSeconds(d))+". Mở Góp nguyên liệu để nhận thành phẩm khi hoàn tất.":"Đã góp "+transferred+" nguyên liệu. Tiến độ đã lưu; góp phần còn thiếu để tự bắt đầu chế biến.";
                    }else if(action.equals("start")){
                        require(job==null,"Mẻ này đã bắt đầu hoặc đã nhận thành phẩm.");
                        NpcQuestRecipe.consume(d,stacks,gold,gems);gold-=NpcQuestRecipe.costGold(d);gems-=NpcQuestRecipe.costGems(d);
                        receipt=new JsonObject();receipt.add("definition",d);receipt.add("requirements",NpcQuestRecipe.receipt(d));receipt.addProperty("run_id",run);
                        try(PreparedStatement q=c.prepareStatement("INSERT INTO web_npc_craft_jobs (run_id,player_id,phase,ready_at,receipt_json,created_at,updated_at) VALUES (?,?,'cooking',TIMESTAMPADD(SECOND,?,CURRENT_TIMESTAMP),?,NOW(),NOW())")){
                            q.setString(1,run);q.setInt(2,p.index);q.setInt(3,NpcQuestRecipe.cookSeconds(d));q.setString(4,receipt.toString());q.executeUpdate();
                        }
                        notice="Đã nộp nguyên liệu và phí. Bắt đầu chế biến trong "+time(NpcQuestRecipe.cookSeconds(d))+". Có thể thoát game; mở lại NPC để nhận thành phẩm khi đủ giờ.";
                    }else if(action.equals("receive")){
                        require(job!=null&&job.phase.equals("cooking"),"Mẻ chưa bắt đầu hoặc đã nhận thành phẩm.");
                        require(job.ready,"Chưa chế biến xong. Còn "+time(job.remaining)+".");
                        GiftRewards.stack(stacks,d.get("item_group").getAsInt(),d.get("item_id").getAsInt(),d.get("item_qty").getAsInt());capacity(p,equipment,stacks);
                        receipt=job.receipt;JsonObject product=new JsonObject();product.addProperty("group",d.get("item_group").getAsInt());product.addProperty("id",d.get("item_id").getAsInt());product.addProperty("quantity",d.get("item_qty").getAsInt());receipt.add("product",product);
                        updateJob(c,p,run,"cooking","product",receipt);
                        notice="Đã nhận "+d.get("item_qty").getAsInt()+" "+NpcQuestRecipe.name(d.get("item_group").getAsInt(),d.get("item_id").getAsInt())+". Giữ đủ thành phẩm trong hành trang và chọn Đổi quà tại NPC.";
                    }else{
                        require(action.equals("exchange")&&job!=null&&job.phase.equals("product"),"Cần chế biến xong và nhận thành phẩm trước khi đổi quà.");
                        NpcQuestRecipe.consumeProduct(d,stacks);int group=NpcQuestRecipe.exchangeGroup(d);
                        JsonArray awarded=new JsonArray();
                        if(group==4||group==7)GiftRewards.stack(stacks,group,NpcQuestRecipe.exchangeId(d),NpcQuestRecipe.exchangeQty(d));
                        else if(group>0)for(int i=0;i<NpcQuestRecipe.exchangeQty(d);i++){Item3 item;if(group==3)item=GiftEquipment.standard(NpcQuestRecipe.exchangeId(d));else{JsonObject spec=new JsonObject();spec.addProperty("group",group);spec.addProperty("id",NpcQuestRecipe.exchangeId(d));spec.addProperty("rank",NpcQuestRecipe.exchangeNumber(d,"exchange_rank",0,group==8?9:15));spec.addProperty("color",NpcQuestRecipe.exchangeNumber(d,"exchange_color",0,group==8?5:4));spec.addProperty("clazz",NpcQuestRecipe.exchangeNumber(d,"exchange_clazz",0,3));item=GiftEquipment.special(spec);item.islock=NpcQuestRecipe.exchangeLocked(d);}int slot=-1;for(int j=0;j<equipment.length;j++)if(equipment[j]==null){slot=j;break;}require(slot>=0,"Hành trang không đủ ô trang bị. Dọn túi rồi đổi lại.");equipment[slot]=item;awarded.add(GiftRewards.equipment(item));}capacity(p,equipment,stacks);
                        gold=CurrencyWallet.GOLD.reward(gold,d.get("gold").getAsLong());gems=CurrencyWallet.GEMS.reward(gems,d.get("gems").getAsLong());
                        coin=CoinWallet.creditQuest(c,p.conn.id,d.get("coin").getAsLong(),"quest:"+run,d.get("title").getAsString());
                        receipt=job.receipt;JsonObject reward=new JsonObject();reward.addProperty("gold",d.get("gold").getAsLong());reward.addProperty("gems",d.get("gems").getAsInt());reward.addProperty("coin",d.get("coin").getAsLong());reward.addProperty("item_group",group);reward.addProperty("item_id",NpcQuestRecipe.exchangeId(d));reward.addProperty("item_qty",NpcQuestRecipe.exchangeQty(d));reward.add("equipment",awarded);receipt.add("exchange",reward);
                        receipt.addProperty("gold_after",gold);receipt.addProperty("gems_after",gems);receipt.addProperty("coin_after",coin);updateJob(c,p,run,"product","exchanged",receipt);
                        try(PreparedStatement q=c.prepareStatement("UPDATE web_npc_quest_runs SET status='completed',rewards_json=?,updated_at=NOW() WHERE run_id=? AND player_id=? AND status='active'")){
                            q.setString(1,receipt.toString());q.setString(2,run);q.setInt(3,p.index);require(q.executeUpdate()==1,"Nhiệm vụ đã đổi quà.");
                        }
                        NpcQuestRuntime.clear(c,p);notice="Đã đổi thành phẩm lấy quà. Nhiệm vụ hoàn tất; biên nhận đã lưu.";
                    }
                    savePlayer(c,p,equipment,stacks,gold,gems);audit(c,p,run,action,receipt);
                    try{c.commit();}catch(SQLException uncertain){p.already_setup=false;p.conn.connected=false;throw uncertain;}
                }catch(Exception e){c.rollback();throw e;}
            }
            System.arraycopy(equipment,0,p.item.bag3,0,equipment.length);p.item.bag47.clear();p.item.bag47.addAll(stacks);p.setWalletBalances(gold,gems);if(action.equals("exchange"))p.conn.coin=coin;
            if(action.equals("exchange"))NpcQuestRuntime.completed(p);
            p.item.char_inventory(3);p.item.char_inventory(4);p.item.char_inventory(7);p.sendWalletBalances();NpcAdminRuntime.notice(p.conn,notice);
        }}finally{EquipmentGate.LOCK.readLock().unlock();}
    }
    private static void capacity(Player p,Item3[] equipment,List<Item47> stacks){int count=stacks.size();for(Item3 i:equipment)if(i!=null)count++;require(count<=p.maxbag,"Hành trang không đủ chỗ. Dọn túi rồi mở lại NPC; mẻ và quyền nhận vẫn được giữ.");}
    private static Job job(Connection c,Player p,String run,boolean lock)throws SQLException{
        try(PreparedStatement q=c.prepareStatement("SELECT phase,UNIX_TIMESTAMP(ready_at) ready_time,GREATEST(0,TIMESTAMPDIFF(SECOND,CURRENT_TIMESTAMP,ready_at)) remaining,ready_at<=CURRENT_TIMESTAMP ready,receipt_json FROM web_npc_craft_jobs WHERE run_id=? AND player_id=?"+(lock?" FOR UPDATE":""))){
            q.setQueryTimeout(5);q.setString(1,run);q.setInt(2,p.index);try(ResultSet r=q.executeQuery()){if(!r.next())return null;return new Job(r.getString("phase"),r.getLong("ready_time"),r.getLong("remaining"),r.getBoolean("ready"),JsonParser.parseString(r.getString("receipt_json")).getAsJsonObject());}
        }
    }
    private static void updateJob(Connection c,Player p,String run,String before,String after,JsonObject receipt)throws SQLException{
        try(PreparedStatement q=c.prepareStatement("UPDATE web_npc_craft_jobs SET phase=?,receipt_json=?,updated_at=NOW() WHERE run_id=? AND player_id=? AND phase=?")){
            q.setString(1,after);q.setString(2,receipt.toString());q.setString(3,run);q.setInt(4,p.index);q.setString(5,before);require(q.executeUpdate()==1,"Trạng thái chế biến đã thay đổi.");
        }
    }
    private static void savePlayer(Connection c,Player p,Item3[] equipment,List<Item47> stacks,long gold,long gems)throws SQLException{
        try(PreparedStatement q=c.prepareStatement("SELECT name FROM player WHERE id=? FOR UPDATE")){q.setInt(1,p.index);try(ResultSet r=q.executeQuery()){require(r.next()&&p.name.equals(r.getString(1)),"Nhân vật không khớp database.");}}
        try(PreparedStatement q=c.prepareStatement("UPDATE player SET item3=?,item4=?,item7=?,vang=?,kimcuong=? WHERE id=?")){
            JsonArray gear=new JsonArray();for(Item3 item:equipment)if(item!=null)gear.add(GiftRewards.equipment(item));q.setString(1,gear.toString());q.setString(2,GiftRewards.stackInventory(stacks,4).toString());q.setString(3,GiftRewards.stackInventory(stacks,7).toString());q.setLong(4,gold);q.setLong(5,gems);q.setInt(6,p.index);require(q.executeUpdate()==1,"Chưa lưu được hành trang.");
        }
    }
    private static void audit(Connection c,Player p,String run,String action,JsonObject receipt)throws SQLException{
        JsonObject log=receipt.deepCopy();log.addProperty("run_id",run);
        try(PreparedStatement q=c.prepareStatement("INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES ('game:npc_quest',?,?,?,'game-server',NOW())")){
            q.setString(1,"npc_craft_"+action);q.setString(2,p.name);q.setString(3,log.toString());q.executeUpdate();
        }
    }
    private static void engines(Connection c)throws SQLException{
        NpcQuestRuntime.engines(c);try(Statement q=c.createStatement();ResultSet r=q.executeQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_npc_craft_jobs'")){
            require(r.next()&&"InnoDB".equalsIgnoreCase(r.getString(1)),"Mở Admin NPC & nhiệm vụ để tạo bảng chế biến InnoDB trước.");
        }
    }
    private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
