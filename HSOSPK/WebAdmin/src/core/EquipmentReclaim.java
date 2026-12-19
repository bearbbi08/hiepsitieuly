package core;

import client.Player;
import io.Message;
import io.Session;
import map.MapService;
import template.*;
import com.google.gson.*;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.sql.*;
import java.time.Instant;
import java.util.*;
import java.util.concurrent.TimeUnit;

/** Online inventory is authoritative. Archive and removal commit together. */
public final class EquipmentReclaim {
    private EquipmentReclaim() { }
    public static int version(){return 1;}
    private record Entry(String location,int slot,Item3 item,JsonArray data,String fingerprint) { }
    private record Capture(String revision,List<Entry> entries) { }

    public static JsonObject scan(Player p) throws Exception {
        Capture captured;
        require(EquipmentGate.LOCK.writeLock().tryLock(3,TimeUnit.SECONDS),"Game đang xử lý trang bị. Thử quét lại.");
        try { synchronized(p){ready(p);captured=capture(p);} }
        finally { EquipmentGate.LOCK.writeLock().unlock(); }
        JsonObject out=new JsonObject();out.addProperty("player",p.name);out.addProperty("revision",captured.revision);out.addProperty("scanned_at",Instant.now().toString());
        JsonArray rows=new JsonArray();int suspicious=0;
        for(Entry e:captured.entries){JsonObject row=describe(e);if(!row.get("status").getAsString().equals("ok"))suspicious++;rows.add(row);}
        out.add("items",rows);out.addProperty("total",rows.size());out.addProperty("suspected",suspicious);return out;
    }

    public static JsonObject reclaim(Player p,JsonObject params,String request,String actor) throws Exception {
        String expected=text(params,"revision",64),reason=text(params,"reason",500);
        require(expected.matches("[a-f0-9]{64}"),"Kết quả quét không hợp lệ.");
        require(params.has("allow_review")&&params.get("allow_review").isJsonPrimitive()&&params.getAsJsonPrimitive("allow_review").isBoolean(),"Thiếu lựa chọn đối chiếu thủ công.");
        boolean allowReview=params.get("allow_review").getAsBoolean();
        JsonElement raw=params.get("items");require(raw!=null&&raw.isJsonArray()&&raw.getAsJsonArray().size()>=1&&raw.getAsJsonArray().size()<=100,"Chọn từ 1 đến 100 trang bị để thu hồi.");
        require(request.matches("[a-f0-9-]{36}"),"Mã lệnh không hợp lệ.");
        try(Connection c=SQL.gI().getConnection()) {
            schema(c);
            require(EquipmentGate.LOCK.writeLock().tryLock(3,TimeUnit.SECONDS),"Game đang xử lý trang bị. Quét lại rồi thử sau.");
            try { synchronized(p) {
                ready(p);Capture current=capture(p);require(current.revision.equals(expected),"Trang bị hoặc phiên đăng nhập đã thay đổi. Quét lại trước khi thu hồi.");
                Map<String,Entry> lookup=new HashMap<>();for(Entry e:current.entries)lookup.put(e.location+":"+e.slot,e);
                List<Entry> selected=new ArrayList<>();Set<String> used=new HashSet<>();JsonArray removed=new JsonArray();
                for(JsonElement value:raw.getAsJsonArray()) {
                    require(value.isJsonObject(),"Dòng thu hồi không hợp lệ.");JsonObject v=value.getAsJsonObject();String location=text(v,"location",8);int slot=integer(v,"slot",0,255);
                    String key=location+":"+slot;Entry e=lookup.get(key);require(e!=null&&used.add(key)&&e.fingerprint.equals(text(v,"fingerprint",64)),"Món đã chuyển vị trí, đổi chỉ số hoặc bị chọn trùng. Quét lại.");
                    JsonObject row=describe(e);String status=row.get("status").getAsString();require(!status.equals("ok"),"Không thu hồi món đang nằm trong giới hạn đối chiếu.");
                    require(!status.equals("review")||allowReview,"Có món cần kiểm tra thủ công. Chọn xác nhận đối chiếu thủ công trước khi thu hồi.");
                    row.add("original",e.data);removed.add(row);selected.add(e);
                }
                Item3[] bag=p.item.bag3.clone(),wear=p.item.wear.clone(),box=p.item.box3.clone();
                JsonObject before=inventory(bag,wear,box);
                for(Entry e:selected)array(e.location,bag,wear,box)[e.slot]=null;
                normalizeAffectedSets(wear,selected);
                JsonObject after=inventory(bag,wear,box);
                boolean committing=false;
                try {
                    try(PreparedStatement q=c.prepareStatement("SELECT name FROM player WHERE id=? FOR UPDATE")){q.setQueryTimeout(5);q.setInt(1,p.index);try(ResultSet rs=q.executeQuery()){require(rs.next()&&p.name.equals(rs.getString(1)),"Không tìm thấy nhân vật trong database.");}}
                    try(PreparedStatement q=c.prepareStatement("INSERT INTO web_equipment_reclaims (request_id,player_id,player_name,actor,reason,before_json,removed_json,after_json,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())")) {
                        q.setQueryTimeout(5);q.setString(1,request);q.setInt(2,p.index);q.setString(3,p.name);q.setString(4,actor);q.setString(5,reason);q.setString(6,before.toString());q.setString(7,removed.toString());q.setString(8,after.toString());q.executeUpdate();
                    }
                    try(PreparedStatement q=c.prepareStatement("UPDATE player SET item3=?,itemwear=?,itembox3=? WHERE id=?")) {
                        q.setQueryTimeout(5);q.setString(1,after.get("item3").toString());q.setString(2,after.get("itemwear").toString());q.setString(3,after.get("itembox3").toString());q.setInt(4,p.index);require(q.executeUpdate()==1,"Chưa lưu được trang bị sau thu hồi.");
                    }
                    JsonObject details=new JsonObject();details.addProperty("request_id",request);details.addProperty("count",selected.size());details.addProperty("reason",reason);details.addProperty("manual_review",allowReview);
                    try(PreparedStatement q=c.prepareStatement("INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES (?,'equipment_reclaim',?,?,'game-server',NOW())")){q.setQueryTimeout(5);q.setString(1,actor);q.setString(2,p.name);q.setString(3,details.toString());q.executeUpdate();}
                    committing=true;
                    try{c.commit();}catch(SQLException uncertain){p.already_setup=false;p.conn.connected=false;throw uncertain;}
                }catch(Exception e){
                    c.rollback();
                    if(!committing&&e instanceof SQLException){System.err.println("Equipment reclaim rolled back: "+((SQLException)e).getSQLState());throw new IllegalArgumentException("Chưa thu hồi được: giao dịch đã hủy, trang bị và bản gốc giữ nguyên. Kiểm tra database rồi quét lại.");}
                    throw e;
                }
                // Keep array identity: a squire can share its owner's bag/chest arrays.
                for(Entry e:selected)array(e.location,p.item.bag3,p.item.wear,p.item.box3)[e.slot]=null;
                for(int slot=0;slot<wear.length;slot++)if(wear[slot]!=null&&wear[slot]!=p.item.wear[slot])p.item.wear[slot].op=wear[slot].op;
                cancelTrading(p);refresh(p);
                JsonObject result=new JsonObject();result.addProperty("message","Đã thu hồi "+selected.size()+" trang bị của "+p.name+". Bản gốc đã lưu trong lịch sử thu hồi.");result.addProperty("archive_id",request);result.addProperty("count",selected.size());return result;
            }} finally {EquipmentGate.LOCK.writeLock().unlock();}
        }
    }

    private static void ready(Player p){require(p.conn!=null&&p.conn.connected&&p.already_setup&&p.skills!=null&&p.isOwner&&!p.isSquire&&p.item!=null&&p.item.bag3!=null&&p.item.box3!=null&&p.item.wear!=null,"Nhân vật chưa sẵn sàng hoặc đang điều khiển đệ tử. Trở về nhân vật chính rồi quét lại.");}
    private static void normalizeAffectedSets(Item3[] wear,List<Entry> removed){
        for(int[] group:new int[][]{{1,7,6},{0,3,9},{8,4,2}}){
            boolean affected=false;for(Entry e:removed)if(e.location.equals("wear"))for(int slot:group)if(e.slot==slot)affected=true;
            if(!affected)continue;
            // Removing a piece disables its set bonus. Work on deep copies so a
            // failed SQL transaction cannot change any remaining live item.
            for(int slot:group){
                Item3 item=wear[slot];if(item==null||!item.isTT()||item.op==null||item.op.contains(null))continue;
                Item3 copy=new Item3(item);copy.op=new ArrayList<>();for(Option op:item.op)copy.op.add(new Option(op.id,op.getParam(0),item.id));
                copy.ReUpdateOption();wear[slot]=copy;
            }
        }
    }
    private static Capture capture(Player p) throws Exception {
        List<Entry> entries=new ArrayList<>();JsonArray revision=new JsonArray();revision.add(p.index);revision.add(p.conn.timeConnect);revision.add("equipment-audit-1");
        for(String loc:new String[]{"bag","wear","box"}) {
            Item3[] items=array(loc,p.item.bag3,p.item.wear,p.item.box3);
            for(int slot=0;slot<items.length;slot++)if(items[slot]!=null){Item3 copy=new Item3(items[slot]);copy.op=items[slot].op==null?null:new ArrayList<>();if(copy.op!=null)for(Option o:items[slot].op)copy.op.add(o==null?null:new Option(o.id,o.getParam(0),copy.id));JsonArray data=equipment(copy);String fingerprint=hash(data.toString());Entry e=new Entry(loc,slot,copy,data,fingerprint);entries.add(e);JsonArray row=new JsonArray();row.add(loc);row.add(slot);row.add(data);revision.add(row);}
        }
        return new Capture(hash(revision.toString()),entries);
    }
    private static JsonObject describe(Entry e){JsonObject row=EquipmentAudit.inspect(e.item);ItemTemplate3 t=EquipmentAudit.template(e.item.id);row.addProperty("location",e.location);row.addProperty("slot",e.slot);row.addProperty("fingerprint",e.fingerprint);row.addProperty("id",e.item.id);row.addProperty("name",t==null?"Không có mẫu":t.getName());row.addProperty("tier",e.item.tier);row.addProperty("star_rank",e.item.tierStar);row.addProperty("color",e.item.color);row.addProperty("locked",e.item.islock);return row;}
    private static Item3[] array(String loc,Item3[] bag,Item3[] wear,Item3[] box){return switch(loc){case "bag"->bag;case "wear"->wear;case "box"->box;default->throw new IllegalArgumentException("Vị trí trang bị không hợp lệ.");};}
    static JsonArray equipment(Item3 i){JsonArray r=new JsonArray();r.add(i.id);r.add(i.clazz);r.add(i.type);r.add(i.level);r.add(i.icon);r.add(i.color);r.add(i.part);r.add(i.islock?1:0);r.add(i.tier);JsonArray ops=new JsonArray();if(i.op!=null)for(Option o:i.op){if(o==null){ops.add(JsonNull.INSTANCE);continue;}JsonArray v=new JsonArray();v.add(o.id);v.add(o.getParam(0));ops.add(v);}r.add(ops);r.add(i.tierStar);r.add(i.time_use);r.add(i.expiry_date);return r;}
    static JsonObject inventory(Item3[] bag,Item3[] wear,Item3[] box){JsonObject o=new JsonObject();for(String loc:new String[]{"bag","wear","box"}){JsonArray rows=new JsonArray();Item3[] items=array(loc,bag,wear,box);for(int n=0;n<items.length;n++){Item3 i=items[n];if(i==null)continue;JsonArray r=equipment(i);if(loc.equals("wear")){JsonArray w=new JsonArray();for(int k=0;k<=6;k++)w.add(r.get(k));w.add(i.tier);w.add(r.get(9));w.add(n);w.add(i.tierStar);w.add(i.expiry_date);r=w;}rows.add(r);}o.add(loc.equals("bag")?"item3":loc.equals("wear")?"itemwear":"itembox3",rows);}return o;}
    private static void schema(Connection c)throws SQLException {try(Statement s=c.createStatement()){s.setQueryTimeout(5);int n=0;try(ResultSet r=s.executeQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('player','web_equipment_reclaims','web_audit')")){while(r.next()){n++;require("InnoDB".equalsIgnoreCase(r.getString(1)),"Các bảng thu hồi phải dùng InnoDB.");}}require(n==3,"Mở mục Thu hồi trang bị trong Buff vật phẩm để khởi tạo bảng lưu bản gốc.");c.rollback();}}
    private static void clearTrade(Player p){p.name_trade="";p.list_item_trade=null;p.lock_trade=false;p.accept_trade=false;p.money_trade=0;try{Message m=new Message(36);m.writer().writeByte(6);p.conn.addmsg(m);m.cleanup();}catch(Exception ignored){}}
    static void cancelTrading(Player p){String other=p.name_trade;if(p.list_item_trade!=null||other!=null&&!other.isEmpty()){synchronized(Session.client_entrys){for(Session s:Session.client_entrys)if(s!=null&&s.p!=null&&s.p!=p&&s.p.name.equals(other)&&p.name.equals(s.p.name_trade))clearTrade(s.p);}clearTrade(p);}if(p.my_store!=null)p.my_store.clear();p.my_store_name="";p.Store_Sell_ToPL="";try{if(p.map!=null){Message m=new Message(-102);m.writer().writeByte(2);m.writer().writeShort(p.index);MapService.send_msg_player_inside(p.map,p,m,true);m.cleanup();}}catch(Exception ignored){}}
    static void refresh(Player p){refresh(p,"Admin đã thu hồi trang bị cần kiểm tra. Giao dịch/gian hàng đang mở đã được đóng.");}
    static void refresh(Player p,String notice){try{p.fashion=Part_fashion.get_part(p);p.item.char_inventory(3);p.item.char_chest(3);Service.send_wear(p);Service.send_char_main_in4(p);if(p.map!=null)MapService.update_in4_2_other_inside(p.map,p);Service.send_notice_box(p.conn,notice);}catch(Exception e){System.err.println("Equipment reclaim refresh: "+e.getClass().getSimpleName());}}
    private static String hash(String value)throws Exception{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(value.getBytes(StandardCharsets.UTF_8)));}
    private static String text(JsonObject o,String k,int max){JsonElement v=o.get(k);require(v!=null&&v.isJsonPrimitive()&&v.getAsJsonPrimitive().isString(),"Thiếu trường "+k+".");String s=v.getAsString().trim();require(!s.isEmpty()&&s.length()<=max,"Trường "+k+" không hợp lệ.");return s;}
    private static int integer(JsonObject o,String k,int min,int max){JsonElement v=o.get(k);require(v!=null&&v.isJsonPrimitive()&&v.getAsJsonPrimitive().isNumber()&&v.getAsString().matches("[0-9]{1,3}"),"Vị trí trang bị không hợp lệ.");int n=v.getAsInt();require(n>=min&&n<=max,"Vị trí trang bị ngoài giới hạn.");return n;}
    private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
