package core;

import client.Player;
import map.Map;
import map.MapService;
import template.EffTemplate;
import java.sql.*;
import java.time.*;
import java.util.*;

/** A two-hour pass keeps the native price; each map has its own daily quota. */
public final class MapVipAccess {
    private static final java.util.Map<Player,Offer> offers=new WeakHashMap<>();
    private static final long DURATION=7_200_000L;
    private static final ZoneId DAY_ZONE=ZoneId.of("Asia/Ho_Chi_Minh");
    private record Offer(int mapId,int zone,long expires,String revision) { }
    private record Ticket(int used,long until,long balance) { }
    private MapVipAccess(){ }
    public static int version(){return 1;}
    public static boolean isVip(Map map){return map!=null&&map.zone_id==1&&MapAdminConfig.hasVip(map.map_id);}
    public static String day(long now){return Instant.ofEpochMilli(now).atZone(DAY_ZONE).toLocalDate().toString();}
    public static void requestEntry(Player p,Map target)throws java.io.IOException {
        if(!p.isOwner||p.isSquire){Service.send_notice_box(p.conn,"Trở về nhân vật chính để vào khu VIP.");return;}
        synchronized(p){synchronized(target){
            try{
                requireTarget(p,target);long now=System.currentTimeMillis();MapAdminConfig.VipPolicy policy=MapAdminConfig.policy(target.map_id);
                long until;int used;
                try(Connection c=SQL.gI().getConnection()){until=activeUntil(p,c);used=usage(c,p.index,target.map_id,now);c.rollback();}
                if(until>now){Ticket ticket=admit(p,target,false,policy);restore(p,ticket);move(p,target);return;}
                if(used>=policy.limit()){Service.send_notice_box(p.conn,"Đã hết lượt vào khu VIP của map này hôm nay ("+used+"/"+policy.limit()+").");return;}
                synchronized(offers){offers.put(p,new Offer(target.map_id,p.map.zone_id,now+60_000L,policy.revision()));}
                Service.send_box_input_yesno(p.conn,-112,"Vào khu VIP "+target.name+" với 20.000 Coin trong 2 giờ? Giới hạn map: "+policy.limit()+" lượt/ngày.");
            }catch(IllegalArgumentException e){Service.send_notice_box(p.conn,e.getMessage());}
            catch(SQLException e){System.err.println("Map VIP request: "+e.getSQLState());Service.send_notice_box(p.conn,"Chưa đọc được lượt VIP. Mở Quản lý MAP để khởi tạo bảng, kiểm tra database rồi thử lại.");}
        }}
    }
    public static void confirm(Player p)throws java.io.IOException {
        Offer offer;synchronized(offers){offer=offers.remove(p);}
        if(offer==null){Service.send_notice_box(p.conn,"Chọn lại khu VIP để xác nhận vé mới.");return;}
        synchronized(p){
            try{
                if(!p.isOwner||p.isSquire||p.map==null||p.map.map_id!=offer.mapId||p.map.zone_id!=offer.zone||System.currentTimeMillis()>offer.expires)throw new IllegalArgumentException("Yêu cầu vào khu VIP đã hết hạn hoặc bạn đã chuyển map. Chọn lại khu.");
                Map[] zones=Map.get_map_by_id(offer.mapId);Map target=zones[1];
                synchronized(target){requireTarget(p,target);MapAdminConfig.VipPolicy policy=MapAdminConfig.policy(target.map_id);if(!policy.revision().equals(offer.revision))throw new IllegalArgumentException("Thiết lập MAP đã thay đổi. Chọn lại khu VIP trước khi mua vé.");Ticket ticket=admit(p,target,true,policy);restore(p,ticket);move(p,target);}
            }catch(IllegalArgumentException e){Service.send_notice_box(p.conn,e.getMessage());}
            catch(SQLException e){System.err.println("Map VIP confirm: "+e.getSQLState());Service.send_notice_box(p.conn,"Chưa xác nhận được vé VIP. Kiểm tra Coin và chọn lại khu; vé đã lưu sẽ không bị thu tiền lần nữa.");}
        }
    }
    /** Final gate for party travel, relogin and direct teleport: never buys a pass. */
    public static boolean authorizeExisting(Player p,Map target){
        if(!isVip(target))return true;
        if(p.isSquire||!p.isOwner)return p.owner!=null&&p.owner!=p&&p.owner.map==target&&target.players.contains(p.owner);
        try{synchronized(p){requireTarget(p,target);Ticket ticket=admit(p,target,false,MapAdminConfig.policy(target.map_id));restore(p,ticket);return true;}}
        catch(Exception e){try{Service.send_notice_box(p.conn,"Chưa có vé/lượt VIP hợp lệ tại map này. Hãy chọn khu 2 để vào.");}catch(Exception ignored){}return false;}
    }
    private static Ticket admit(Player p,Map target,boolean buy,MapAdminConfig.VipPolicy policy)throws SQLException {
        long now=System.currentTimeMillis();String today=day(now),request="vip:"+UUID.randomUUID();
        // Seed GM defaults through the same wallet before starting the ticket transaction.
        CoinWallet.balance(p.conn.id);
        try(Connection c=SQL.gI().getConnection()){
            try{
                try(Statement q=c.createStatement();ResultSet r=q.executeQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_map_vip_usage'")){if(!r.next()||!"InnoDB".equalsIgnoreCase(r.getString(1)))throw new SQLException("VIP usage requires InnoDB");}
                try(PreparedStatement q=c.prepareStatement("SELECT coin FROM account WHERE id=? FOR UPDATE")){q.setInt(1,p.conn.id);try(ResultSet r=q.executeQuery()){if(!r.next())throw new SQLException("Account missing");}}
                int used=0;long local=0,global=0;String savedDay="";
                try(PreparedStatement q=c.prepareStatement("SELECT map_id,usage_day,used,pass_until FROM web_map_vip_usage WHERE player_id=? ORDER BY map_id FOR UPDATE")){q.setInt(1,p.index);try(ResultSet r=q.executeQuery()){while(r.next()){global=Math.max(global,r.getLong(4));if(r.getInt(1)==target.map_id){savedDay=r.getString(2);used=r.getInt(3);local=r.getLong(4);}}}}
                if(!today.equals(savedDay))used=0;
                EffTemplate eff=p.get_EffDefault(-127);if(eff!=null)global=Math.max(global,eff.time);
                long cost=0,until=local;
                if(local<=now){
                    if(used>=policy.limit())throw new IllegalArgumentException("Đã hết lượt vào khu VIP của map này hôm nay ("+used+"/"+policy.limit()+").");
                    if(global<=now){if(!buy)throw new IllegalArgumentException("Cần mua vé VIP.");cost=20_000;global=now+DURATION;}
                    until=global;used++;
                }
                long balance=CoinWallet.debitMapVip(c,p.conn.id,cost,request,target.map_id);
                try(PreparedStatement q=c.prepareStatement("INSERT INTO web_map_vip_usage (player_id,map_id,usage_day,used,pass_until,updated_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE usage_day=VALUES(usage_day),used=VALUES(used),pass_until=VALUES(pass_until),updated_at=NOW()")){q.setInt(1,p.index);q.setInt(2,target.map_id);q.setString(3,today);q.setInt(4,used);q.setLong(5,until);q.executeUpdate();}
                c.commit();return new Ticket(used,until,balance);
            }catch(SQLException|RuntimeException e){c.rollback();throw e;}
        }
    }
    private static long activeUntil(Player p,Connection c)throws SQLException{long until=0;EffTemplate eff=p.get_EffDefault(-127);if(eff!=null)until=eff.time;try(PreparedStatement q=c.prepareStatement("SELECT MAX(pass_until) FROM web_map_vip_usage WHERE player_id=?")){q.setInt(1,p.index);try(ResultSet r=q.executeQuery()){if(r.next())until=Math.max(until,r.getLong(1));}}return until;}
    private static int usage(Connection c,int player,int map,long now)throws SQLException{try(PreparedStatement q=c.prepareStatement("SELECT used FROM web_map_vip_usage WHERE player_id=? AND map_id=? AND usage_day=?")){q.setInt(1,player);q.setInt(2,map);q.setString(3,day(now));try(ResultSet r=q.executeQuery()){return r.next()?r.getInt(1):0;}}}
    private static void restore(Player p,Ticket ticket){p.conn.coin=ticket.balance;p.countz2=ticket.used;p.add_EffDefault(-127,1,ticket.until);}
    private static void requireTarget(Player p,Map target){if(!isVip(target)||p.conn==null||!p.conn.connected||p.MainEff==null)throw new IllegalArgumentException("Nhân vật/khu VIP chưa sẵn sàng.");if((target.map_id==36||target.map_id==50)&&p.level<40)throw new IllegalArgumentException("Yêu cầu level 40 trở lên để vào map này.");if(!target.players.contains(p)&&target.players.size()>=target.maxplayer)throw new IllegalArgumentException("Khu VIP đã đầy. Chưa thu Coin hoặc lượt vào.");}
    private static void move(Player p,Map target){MapService.leave(p.map,p);p.map=target;MapService.enter(target,p);}
}
