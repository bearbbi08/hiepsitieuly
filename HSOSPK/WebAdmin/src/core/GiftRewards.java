package core;

import client.Player;
import com.google.gson.*;
import io.Session;
import java.io.IOException;
import java.sql.*;
import java.util.*;
import template.*;

/** Extended giftcodes: inventory, wallet, use limit and receipt commit together. */
public final class GiftRewards {
    private GiftRewards() { }
    public static int version() { return 1; }

    public static boolean isExtended(int giftId) throws SQLException {
        try(Connection c=SQL.gI().getConnection();PreparedStatement s=c.prepareStatement("SELECT 1 FROM web_gift_rewards WHERE gift_id=?")) {
            s.setInt(1,giftId);try(ResultSet rs=s.executeQuery()){return rs.next();}
        } catch(SQLException e) { if(e.getErrorCode()==1146)return false;throw e; }
    }

    private static boolean retryable(SQLException e) { return "40001".equals(e.getSQLState())||e.getErrorCode()==1213||e.getErrorCode()==1205||e.getErrorCode()==1020; }

    /** False only for a legacy giftcode; an extended-code failure never falls through. */
    public static boolean redeem(Session session,String code) throws IOException {
        boolean extended;
        try(Connection c=SQL.gI().getConnection(); PreparedStatement s=c.prepareStatement("SELECT 1 FROM giftcode g JOIN web_gift_rewards r ON r.gift_id=g.id WHERE g.giftname=?")) {
            s.setString(1,code);try(ResultSet rs=s.executeQuery()) { extended=rs.next(); } c.rollback();
        } catch(SQLException e) {
            if(e.getErrorCode()==1146) return false; // Existing installations without any extended codes.
            Service.send_notice_box(session,"Chưa kiểm tra được giftcode. Hãy thử lại sau.");return true;
        }
        if(!extended) return false;
        Player p=session.p;
        if(p==null || !p.isOwner || !p.already_setup || session.status!=0) return true;
        synchronized(p) {
            try {
                for(int attempt=0;;attempt++) {
                    try { award(session,code);break; }
                    catch(SQLException e) { if(attempt>=2||!retryable(e))throw e;Thread.sleep(20L*(attempt+1)); }
                }
            }
            catch(IllegalArgumentException e) { Service.send_notice_box(session,e.getMessage()); }
            catch(Exception e) {
                System.err.println("Giftcode: "+e.getClass().getSimpleName()+": "+e.getMessage());
                Service.send_notice_box(session,"Chưa xác nhận được kết quả. Đăng nhập lại rồi kiểm tra Coin và hành trang trước khi thử lại.");
            }
        }
        return true;
    }

    private static void award(Session session,String code) throws Exception {
        Player p=session.p;
        Item3[] bag=p.item.bag3.clone();
        List<Item47> stacks=new ArrayList<>(); for(Item47 it:p.item.bag47) if(it!=null) stacks.add(new Item47(it));
        List<String> codes=new ArrayList<>(p.giftcode);
        long gold=p.get_vang(),gems=p.getNgocBalance(); long coin=0,balance=0; int giftId;
        JsonArray awarded=new JsonArray();
        try(Connection c=SQL.gI().getConnection()) {
            // Every mutable row is explicitly locked. A fresh statement snapshot
            // also avoids stale-read errors while another thread updates Coin.
            c.setTransactionIsolation(Connection.TRANSACTION_READ_COMMITTED);
            try {
                try(PreparedStatement s=c.prepareStatement("SELECT g.*,r.version AS reward_version,r.coin AS reward_coin,r.equipment_json FROM giftcode g JOIN web_gift_rewards r ON r.gift_id=g.id WHERE g.giftname=? FOR UPDATE")) {
                    s.setString(1,code);
                    try(ResultSet rs=s.executeQuery()) {
                        require(rs.next(),"Giftcode không còn tồn tại."); giftId=rs.getInt("id");
                        require(rs.getInt("reward_version")==1,"Giftcode dùng phiên bản chưa được hỗ trợ.");
                        require(rs.getInt("limit")>0,"Giftcode đã hết lượt sử dụng.");
                        String target=rs.getString("giftfor");require("0".equals(target)||p.name.equals(target),"Giftcode dành cho nhân vật khác.");
                        require(codes.stream().noneMatch(code::equalsIgnoreCase),"Bạn đã nhận giftcode này rồi.");
                        try(PreparedStatement q=c.prepareStatement("SELECT 1 FROM web_gift_redemptions WHERE gift_id=? AND player_id=?")) {
                            q.setInt(1,giftId);q.setInt(2,p.index);try(ResultSet used=q.executeQuery()) { require(!used.next(),"Bạn đã nhận giftcode này rồi."); }
                        }
                        coin=rs.getLong("reward_coin");require(coin>=0&&coin<=CoinWallet.MAX,"Coin trong giftcode ngoài giới hạn.");
                        long addGold=rs.getLong("vang"),addGems=rs.getLong("ngoc");
                        require(addGold>=0&&addGems>=0,"Quà tiền tệ không hợp lệ.");
                        gold=CurrencyWallet.GOLD.reward(gold,addGold); gems=CurrencyWallet.GEMS.reward(gems,addGems);
                        require(array(rs.getString("item5")).isEmpty()&&array(rs.getString("item47random")).isEmpty()&&rs.getInt("countrandom")==0,"Mã mở rộng chứa loại quà chưa hỗ trợ.");
                        for(JsonElement raw:array(rs.getString("item3"))) {
                            JsonArray row=raw.getAsJsonArray();Item3 it=GiftEquipment.standard(integer(row.get(0),0,32767));add(bag,it);awarded.add(equipment(it));
                        }
                        for(int group:new int[]{4,7}) for(JsonElement raw:array(rs.getString("item"+group))) {
                            JsonArray row=raw.getAsJsonArray();int id=integer(row.get(0),0,32767),qty=integer(row.get(1),1,32000);
                            require(group==4?id<ItemTemplate4.item.size()&&ItemTemplate4.item.get(id)!=null:id<ItemTemplate7.item.size()&&ItemTemplate7.item.get(id)!=null,"Không tìm thấy vật phẩm trong game.");
                            stack(stacks,group,id,qty);
                        }
                        JsonArray special=array(rs.getString("equipment_json"));require(special.size()<=30,"Quá nhiều dòng quà.");int equipmentCount=0;
                        for(JsonElement raw:special) {
                            JsonObject row=raw.getAsJsonObject();int qty=GiftEquipment.number(row,"quantity",1,100);equipmentCount+=qty;require(equipmentCount<=100,"Quá nhiều trang bị.");
                            for(int i=0;i<qty;i++) { Item3 it=GiftEquipment.special(row);add(bag,it);awarded.add(equipment(it)); }
                        }
                    }
                }
                int used=stacks.size();for(Item3 it:bag) if(it!=null)used++;
                require(used<=p.maxbag,"Hành trang không đủ ô trống cho toàn bộ giftcode.");
                codes.add(code);
                // All account writers serialize on this row; no cached Coin value is written.
                balance=CoinWallet.creditGift(c,session.id,coin,"gift:"+giftId+":"+p.index,code);
                try(PreparedStatement s=c.prepareStatement("SELECT name,giftcode FROM player WHERE id=? FOR UPDATE")) {
                    s.setInt(1,p.index);try(ResultSet rs=s.executeQuery()) {
                        require(rs.next()&&p.name.equals(rs.getString(1)),"Không tìm thấy nhân vật trong database.");
                        for(JsonElement old:JsonParser.parseString(rs.getString(2)).getAsJsonArray()) require(!code.equalsIgnoreCase(old.getAsString()),"Bạn đã nhận giftcode này rồi.");
                    }
                }
                try(PreparedStatement s=c.prepareStatement("UPDATE player SET item3=?,item4=?,item7=?,vang=?,kimcuong=?,giftcode=? WHERE id=?")) {
                    s.setString(1,inventory(bag).toString());s.setString(2,stackInventory(stacks,4).toString());s.setString(3,stackInventory(stacks,7).toString());s.setLong(4,gold);s.setLong(5,gems);s.setString(6,new Gson().toJson(codes));s.setInt(7,p.index);require(s.executeUpdate()==1,"Chưa lưu được nhân vật.");
                }
                try(PreparedStatement s=c.prepareStatement("UPDATE giftcode SET `limit`=`limit`-1 WHERE id=? AND `limit`>0")) { s.setInt(1,giftId);require(s.executeUpdate()==1,"Giftcode đã hết lượt."); }
                JsonObject receipt=new JsonObject();receipt.add("equipment",awarded);receipt.add("item4",stackInventory(stacks,4));receipt.add("item7",stackInventory(stacks,7));receipt.addProperty("gold_after",gold);receipt.addProperty("gems_after",gems);receipt.addProperty("coin",coin);receipt.addProperty("coin_after",balance);
                try(PreparedStatement s=c.prepareStatement("INSERT INTO web_gift_redemptions (gift_id,player_id,account_id,code,coin,rewards_json,created_at) VALUES (?,?,?,?,?,?,NOW())")) { s.setInt(1,giftId);s.setInt(2,p.index);s.setInt(3,session.id);s.setString(4,code);s.setLong(5,coin);s.setString(6,receipt.toString());s.executeUpdate(); }
                try(PreparedStatement s=c.prepareStatement("INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES ('game:giftcode','giftcode_redeem',?,?,'game-server',NOW())")) { s.setString(1,p.name);receipt.addProperty("code",code);s.setString(2,receipt.toString());s.executeUpdate(); }
                try { c.commit(); }
                catch(SQLException uncertain) {
                    if(retryable(uncertain)) throw uncertain;
                    // Never let a later autosave overwrite a possibly committed reward.
                    session.connected=false;p.already_setup=false;throw uncertain;
                }
            } catch(Exception e) { c.rollback();throw e; }
        }
        p.item.bag3=bag;p.item.bag47=stacks;p.setWalletBalances(gold,gems);p.giftcode=codes;session.coin=balance;
        p.item.char_inventory(3);p.item.char_inventory(4);p.item.char_inventory(7);p.sendWalletBalances();
        Service.send_notice_box(session,"Nhận giftcode "+code+" thành công."+(coin>0?"\nĐã cộng "+Util.number_format(coin)+" Coin vào tài khoản.":""));
    }

    static JsonArray equipment(Item3 it) {
        JsonArray row=new JsonArray();row.add(it.id);row.add(it.clazz);row.add(it.type);row.add(it.level);row.add(it.icon);row.add(it.color);row.add(it.part);row.add(it.islock?1:0);row.add(it.tier);
        JsonArray options=new JsonArray();for(Option op:it.op) { JsonArray o=new JsonArray();o.add(op.id);o.add(op.getParam(0));options.add(o); }row.add(options);row.add(it.tierStar);row.add(it.time_use);row.add(it.expiry_date);return row;
    }
    static JsonArray inventory(Item3[] bag) { JsonArray rows=new JsonArray();for(Item3 it:bag)if(it!=null)rows.add(equipment(it));return rows; }
    static JsonArray stackInventory(List<Item47> bag,int group) { JsonArray rows=new JsonArray();for(Item47 it:bag)if(it.category==group) { JsonArray row=new JsonArray();row.add(it.id);row.add(it.quantity);rows.add(row); }return rows; }
    private static JsonArray array(String json) { JsonArray a=JsonParser.parseString(json==null?"[]":json).getAsJsonArray();require(a.size()<=100,"Quá nhiều phần thưởng.");return a; }
    private static int integer(JsonElement v,int min,int max) { require(v.isJsonPrimitive()&&v.getAsJsonPrimitive().isNumber()&&v.getAsString().matches("[0-9]{1,10}"),"Số lượng quà không hợp lệ.");long n=v.getAsLong();require(n>=min&&n<=max,"Giá trị quà ngoài giới hạn.");return(int)n; }
    private static void add(Item3[] bag,Item3 item) { for(int i=0;i<bag.length;i++)if(bag[i]==null){bag[i]=item;return;}throw new IllegalArgumentException("Hành trang không đủ chỗ cho trang bị."); }
    static void stack(List<Item47> bag,int group,int id,int quantity) { Item47 found=null;for(Item47 it:bag)if(it.category==group&&it.id==id){require(found==null,"Hành trang có vật phẩm trùng; hãy đăng nhập lại.");found=it;}if(found==null){found=new Item47();found.id=(short)id;found.category=(byte)group;bag.add(found);}int total=found.quantity+quantity;require(total<=32000,"Tổng vật phẩm cùng loại vượt 32.000. Hãy dọn hành trang trước.");found.quantity=(short)total; }
    private static void require(boolean test,String message) { GiftEquipment.require(test,message); }
}
