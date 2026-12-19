package core;
import client.Pet;
import client.Player;
import com.google.gson.*;
import template.*;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.sql.*;
import java.util.*;
import java.util.concurrent.TimeUnit;

/** Online assets are authoritative; an archive and replacement commit together. */
public final class AssetEditor {
 private AssetEditor(){}public static int version(){return 1;}public static int percentLimitsVersion(){return 2;}
 private static boolean gem(int id){return id>=58&&id<=60||id>=100&&id<=107;}
 public static boolean percent(int id){id&=255;return id>=7&&id<=13||id>=15&&id<=20||id>=27&&id<=36||id<OptionItem.entrys.size()&&OptionItem.entrys.get(id).getIspercent()==1;}
 public static JsonArray catalog(){JsonArray rows=new JsonArray();for(int id=0;id<Math.min(256,OptionItem.entrys.size());id++){JsonObject o=new JsonObject();o.addProperty("id",id);o.addProperty("name",OptionItem.entrys.get(id).getName());o.addProperty("percent",percent(id));o.addProperty("min",gem(id)?-1:0);o.addProperty("maximum",2_000_000_000);rows.add(o);}return rows;}
 public static JsonArray options(JsonElement raw,boolean pet){
  require(raw!=null&&raw.isJsonArray()&&raw.getAsJsonArray().size()<=64,"Tối đa 64 thuộc tính.");JsonArray out=new JsonArray();Set<Integer> seen=new HashSet<>();
  for(JsonElement e:raw.getAsJsonArray()){require(e.isJsonArray()&&e.getAsJsonArray().size()==(pet?3:2),"Dòng thuộc tính không hợp lệ.");JsonArray r=e.getAsJsonArray();JsonObject p=new JsonObject();p.add("id",r.get(0));int id=integer(p,"id",0,Math.min(255,OptionItem.entrys.size()-1));require(seen.add(id),"Không chọn trùng thuộc tính.");p.add("value",r.get(1));int max=2_000_000_000;int value=integer(p,"value",gem(id)?-1:0,max);if(gem(id))require(value>=-1&&value<ItemTemplate7.item.size(),"Mã ngọc khảm phải thuộc danh mục game.");JsonArray clean=new JsonArray();clean.add(id);clean.add(value);if(pet){p.add("max",r.get(2));int n=integer(p,"max",0,max);require(n==0||n>=value,"Giá trị lớn nhất của pet không được nhỏ hơn giá trị gốc.");clean.add(n);}out.add(clean);}return out;
 }
 public static long petBonus(Player p,int id){if(p.mypet!=null)for(Pet pet:p.mypet)if(pet!=null&&pet.is_follow&&!pet.is_hatch&&(pet.expiry_date==0||pet.expiry_date>System.currentTimeMillis())){long value=0;for(Option op:pet.adminOptions)if(op.id==(byte)id)value+=op.getParam(0);return value;}return 0;}
 public static JsonArray encodePet(Pet p){
  JsonArray a=new JsonArray();a.add(p.level);a.add(p.type);a.add(p.icon);a.add(p.nframe);a.add(p.color);a.add(p.grown);a.add(p.maxgrown);a.add(p.point1);a.add(p.point2);a.add(p.point3);a.add(p.point4);a.add(p.maxpoint);a.add(p.exp);a.add(p.is_follow?1:0);a.add(p.is_hatch?1:0);a.add(p.time_born);JsonArray ops=new JsonArray();for(Option_pet op:p.op){JsonArray r=new JsonArray();r.add(op.id);r.add(op.param);r.add(op.maxdam);ops.add(r);}a.add(ops);a.add(p.expiry_date);JsonArray owner=new JsonArray();for(Option op:p.adminOptions){JsonArray r=new JsonArray();r.add(op.id);r.add(op.getParam(0));owner.add(r);}a.add(owner);return a;
 }
 private static JsonObject state(Player p,Item3[] bag,Item3[] wear,Item3[] box,List<Pet> pets){JsonObject o=EquipmentReclaim.inventory(bag,wear,box);JsonArray a=new JsonArray();for(Pet pet:pets)a.add(encodePet(pet));o.add("pet",a);return o;}
 private static JsonObject state(Player p){return state(p,p.item.bag3,p.item.wear,p.item.box3,p.mypet);}
 private static String revision(Player p,JsonObject state){return hash((p.index+":"+p.conn.timeConnect+":"+state).getBytes(StandardCharsets.UTF_8));}
 private static void ready(Player p){require(p!=null&&p.conn!=null&&p.conn.connected&&p.already_setup&&p.isOwner&&!p.isSquire&&p.skills!=null&&p.item!=null&&p.mypet!=null,"Chọn nhân vật chính đang online và đã vào game.");}
 private static Item3[] items(Player p,String kind){return switch(kind){case "bag"->p.item.bag3;case "wear"->p.item.wear;case "box"->p.item.box3;default->throw new IllegalArgumentException("Vị trí trang bị không hợp lệ.");};}
 public static JsonObject snapshot(Player p)throws Exception{
  require(EquipmentGate.LOCK.writeLock().tryLock(3,TimeUnit.SECONDS),"Game đang xử lý vật phẩm. Thử lại.");try{synchronized(p){ready(p);JsonObject out=new JsonObject();out.addProperty("player",p.name);out.addProperty("revision",revision(p,state(p)));out.add("catalog",catalog());JsonArray rows=new JsonArray();
   for(String kind:List.of("bag","wear","box")){Item3[] a=items(p,kind);for(int slot=0;slot<a.length;slot++)if(a[slot]!=null){Item3 i=a[slot];JsonObject o=new JsonObject();o.addProperty("kind",kind);o.addProperty("slot",slot);o.addProperty("id",i.id);o.addProperty("name",i.name);o.addProperty("category",category(i));o.addProperty("fingerprint",hash(EquipmentReclaim.equipment(i).toString().getBytes(StandardCharsets.UTF_8)));o.add("data",gearData(i));rows.add(o);}}
   for(int slot=0;slot<p.mypet.size();slot++){Pet pet=p.mypet.get(slot);JsonObject o=new JsonObject();o.addProperty("kind","pet");o.addProperty("slot",slot);o.addProperty("id",pet.get_id());o.addProperty("name",pet.name);o.addProperty("category","Pet");o.addProperty("fingerprint",hash(encodePet(pet).toString().getBytes(StandardCharsets.UTF_8)));o.add("data",petData(pet));rows.add(o);}out.add("rows",rows);out.addProperty("observed_at",java.time.Instant.now().toString());return out;
  }}finally{EquipmentGate.LOCK.writeLock().unlock();}
 }
 private static String category(Item3 item) {
  if (Helps.CheckItem.isMeDay(item.id)) return "Mề đay";
  if (item.isTT()) return "Tinh Tú";
  if (item.type == 7) return "Cánh";
  if (item.type == 23) return "Áo choàng";
  if (Helps.CheckItem.isArmor(item.id)) return "Giáp";
  return "Trang bị thường";
 }
 private static int gearLevelMax(Item3 item) {
  ItemTemplate3 template = EquipmentAudit.template(item.id);
  int nativeLevel = template == null ? 0 : template.getLevel();
  return Math.max(Manager.gI().lvmax, Math.max(item.level, nativeLevel));
 }
 private static JsonObject gearData(Item3 i){JsonObject o=new JsonObject();o.addProperty("level",i.level);o.addProperty("level_max",gearLevelMax(i));o.addProperty("is_star",i.isTT());o.addProperty("is_wing",i.type==7);o.addProperty("is_medal",Helps.CheckItem.isMeDay(i.id));o.addProperty("color",i.color);o.addProperty("clazz",i.clazz);o.addProperty("tier",i.tier);o.addProperty("star_rank",i.tierStar);o.addProperty("locked",i.islock);o.addProperty("expiry_date",i.expiry_date);o.addProperty("wing_count",i.op==null?0:i.getWingActiveCount());JsonArray a=new JsonArray();if(i.op!=null)for(Option op:i.op)if(op!=null&&!Item3.isWingActiveCountOption(op)){JsonArray r=new JsonArray();r.add(op.id&255);r.add(op.getParam(0));a.add(r);}o.add("options",a);return o;}
 private static JsonObject petData(Pet p){JsonObject o=new JsonObject();o.addProperty("level",p.level);o.addProperty("level_max",Math.min(Manager.gI().lvmax,Level.entrys.size()));o.addProperty("color",p.color);o.addProperty("grown",p.grown);o.addProperty("maxgrown",p.maxgrown);o.addProperty("point1",p.point1);o.addProperty("point2",p.point2);o.addProperty("point3",p.point3);o.addProperty("point4",p.point4);o.addProperty("maxpoint",p.maxpoint);o.addProperty("exp",p.exp);o.addProperty("expiry_date",p.expiry_date);JsonArray a=new JsonArray();for(Option_pet op:p.op){JsonArray r=new JsonArray();r.add(op.id&255);r.add(op.param);r.add(op.maxdam);a.add(r);}o.add("options",a);JsonArray owner=new JsonArray();for(Option op:p.adminOptions){JsonArray r=new JsonArray();r.add(op.id&255);r.add(op.getParam(0));owner.add(r);}o.add("owner_options",owner);return o;}
 private static Item3 gear(Item3 old,JsonObject data){Item3 i=new Item3(old);i.level=(short)integer(data,"level",1,gearLevelMax(old));i.color=(byte)integer(data,"color",0,5);i.clazz=(byte)integer(data,"clazz",0,4);i.tier=(byte)integer(data,"tier",0,15);i.tierStar=(byte)integer(data,"star_rank",0,9);require(i.isTT()||i.tierStar==0,"Cấp Tinh Tú chỉ dùng cho đồ Tinh Tú.");require(!Helps.CheckItem.isMeDay(i.id)||i.color<=4,"Mề đay có phẩm chất 0–4.");i.islock=bool(data,"locked");i.expiry_date=longNumber(data,"expiry_date",0,253402300799000L);i.op=new ArrayList<>();for(JsonElement e:options(data.get("options"),false)){JsonArray r=e.getAsJsonArray();i.op.add(new Option(r.get(0).getAsInt(),r.get(1).getAsInt(),i.id));}int count=integer(data,"wing_count",0,1000000);require(old.type==7||count==0,"Chỉ cánh có số lượt kích hoạt.");if(old.type==7)i.setWingActiveCount(count);i.opMedal=new ArrayList<>();i.UpdateName();return i;}
 private static Pet pet(Pet old,JsonObject data){Pet p=new Pet();p.setup((org.json.simple.JSONArray)org.json.simple.JSONValue.parse(encodePet(old).toString()));p.time_eat=old.time_eat;p.level=(short)integer(data,"level",1,Math.min(Manager.gI().lvmax,Level.entrys.size()));p.color=(byte)integer(data,"color",0,5);p.maxgrown=(short)integer(data,"maxgrown",1,32767);p.grown=(short)integer(data,"grown",0,p.maxgrown);p.maxpoint=(short)integer(data,"maxpoint",0,32767);p.point1=(short)integer(data,"point1",0,p.maxpoint);p.point2=(short)integer(data,"point2",0,p.maxpoint);p.point3=(short)integer(data,"point3",0,p.maxpoint);p.point4=(short)integer(data,"point4",0,p.maxpoint);p.exp=longNumber(data,"exp",0,Math.min(9000000000000000L,Level.entrys.get(p.level-1).exp));p.expiry_date=longNumber(data,"expiry_date",0,253402300799000L);p.op=new ArrayList<>();for(JsonElement e:options(data.get("options"),true)){JsonArray r=e.getAsJsonArray();p.op.add(new Option_pet(r.get(0).getAsInt(),r.get(1).getAsInt(),r.get(2).getAsInt()));}p.adminOptions=new ArrayList<>();for(JsonElement e:options(data.get("owner_options"),false)){JsonArray r=e.getAsJsonArray();p.adminOptions.add(new Option(r.get(0).getAsInt(),r.get(1).getAsInt()));}return p;}
 public static JsonObject edit(Player p,JsonObject params,String request,String actor)throws Exception{
  String kind=text(params,"kind",8),expected=text(params,"revision",64),fingerprint=text(params,"fingerprint",64),reason=text(params,"reason",500);int slot=integer(params,"slot",0,255);JsonObject data=object(params,"data");
  require(EquipmentGate.LOCK.writeLock().tryLock(3,TimeUnit.SECONDS),"Game đang xử lý vật phẩm. Thử lại.");try{synchronized(p){ready(p);JsonObject before=state(p);require(expected.equals(revision(p,before)),"Trang bị, pet hoặc phiên đăng nhập đã thay đổi. Tải lại trước khi chỉnh.");
   Item3 changed=null;Pet changedPet=null;Item3[] bag=p.item.bag3.clone(),wear=p.item.wear.clone(),box=p.item.box3.clone();List<Pet> pets=new ArrayList<>(p.mypet);
   if(kind.equals("pet")){require(slot<pets.size(),"Pet không còn ở vị trí đã chọn.");Pet old=pets.get(slot);require(hash(encodePet(old).toString().getBytes(StandardCharsets.UTF_8)).equals(fingerprint),"Pet đã thay đổi. Tải lại.");changedPet=pet(old,data);pets.set(slot,changedPet);}
   else{Item3[] a=items(p,kind);require(slot<a.length&&a[slot]!=null,"Món đồ không còn ở vị trí đã chọn.");Item3 old=a[slot];require(hash(EquipmentReclaim.equipment(old).toString().getBytes(StandardCharsets.UTF_8)).equals(fingerprint),"Món đồ đã đổi thông số. Tải lại.");changed=gear(old,data);switch(kind){case "bag"->bag[slot]=changed;case "wear"->wear[slot]=changed;case "box"->box[slot]=changed;}}
   JsonObject after=state(p,bag,wear,box,pets);boolean committing=false;
   try(Connection c=SQL.gI().getConnection()){try{
    try(Statement q=c.createStatement()){q.setQueryTimeout(5);int count=0;try(ResultSet rs=q.executeQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('player','web_asset_edits','web_audit')")){while(rs.next()){count++;require("InnoDB".equalsIgnoreCase(rs.getString(1)),"Bảng chỉnh thông số phải dùng InnoDB.");}}require(count==3,"Mở trang chỉnh thông số để tạo bảng bản gốc trước khi lưu.");c.rollback();}
    try(PreparedStatement q=c.prepareStatement("SELECT name FROM player WHERE id=? FOR UPDATE")){q.setQueryTimeout(5);q.setInt(1,p.index);try(ResultSet rs=q.executeQuery()){require(rs.next()&&p.name.equals(rs.getString(1)),"Không tìm thấy nhân vật.");}}
    try(PreparedStatement q=c.prepareStatement("INSERT INTO web_asset_edits (request_id,player_id,player_name,actor,reason,kind,slot,before_json,after_json,created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())")){q.setQueryTimeout(5);q.setString(1,request);q.setInt(2,p.index);q.setString(3,p.name);q.setString(4,actor);q.setString(5,reason);q.setString(6,kind);q.setInt(7,slot);q.setString(8,before.toString());q.setString(9,after.toString());q.executeUpdate();}
    try(PreparedStatement q=c.prepareStatement("UPDATE player SET item3=?,itemwear=?,itembox3=?,pet=? WHERE id=?")){q.setQueryTimeout(5);q.setString(1,after.get("item3").toString());q.setString(2,after.get("itemwear").toString());q.setString(3,after.get("itembox3").toString());q.setString(4,after.get("pet").toString());q.setInt(5,p.index);require(q.executeUpdate()==1,"Không lưu được thông số mới.");}
    JsonObject detail=new JsonObject();detail.addProperty("request_id",request);detail.addProperty("kind",kind);detail.addProperty("slot",slot);detail.addProperty("reason",reason);try(PreparedStatement q=c.prepareStatement("INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES (?,'asset_edit',?,?,'game-server',NOW())")){q.setString(1,actor);q.setString(2,p.name);q.setString(3,detail.toString());q.executeUpdate();}
    committing=true;try{c.commit();}catch(SQLException uncertain){p.already_setup=false;p.conn.connected=false;throw uncertain;}
   }catch(Exception e){c.rollback();if(!committing&&e instanceof SQLException)throw new IllegalArgumentException("Chưa ghi được bản gốc/thông số: giao dịch đã hủy, món đồ và pet giữ nguyên.",e);throw e;}}
   if(kind.equals("pet"))p.mypet.set(slot,changedPet);else items(p,kind)[slot]=changed;EquipmentReclaim.cancelTrading(p);EquipmentReclaim.refresh(p,"Admin đã cập nhật thông số trang bị/pet. Giao dịch và gian hàng đã đóng.");JsonObject out=new JsonObject();out.addProperty("archive_id",request);out.addProperty("message","Đã chỉnh thông số "+(kind.equals("pet")?"pet":"trang bị")+" của "+p.name+". Bản gốc đã lưu; giới hạn nhân vật vẫn áp dụng.");return out;
  }}finally{EquipmentGate.LOCK.writeLock().unlock();}
 }
 public static JsonObject object(JsonObject p,String key){JsonElement e=p.get(key);require(e!=null&&e.isJsonObject(),"Thiếu thông số "+key+".");return e.getAsJsonObject();}
 public static int integer(JsonObject p,String key,int min,int max){return (int)longNumber(p,key,min,max);}
 public static long longNumber(JsonObject p,String key,long min,long max){JsonElement e=p.get(key);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isNumber()&&e.getAsString().matches("-?[0-9]{1,16}"),"Thông số "+key+" cần là số nguyên.");long n=e.getAsLong();require(n>=min&&n<=max,"Thông số "+key+" phải từ "+min+" đến "+max+".");return n;}
 public static String text(JsonObject p,String key,int max){JsonElement e=p.get(key);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isString(),"Thiếu "+key+".");String s=e.getAsString().trim();require(!s.isEmpty()&&s.length()<=max,"Trường "+key+" không hợp lệ.");return s;}
 public static boolean bool(JsonObject p,String key){JsonElement e=p.get(key);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isBoolean(),"Trường "+key+" cần là bật/tắt.");return e.getAsBoolean();}
 public static String hash(byte[] bytes){if(bytes==null)return "missing";try{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(bytes));}catch(Exception e){throw new IllegalStateException(e);}}
 public static void require(boolean ok,String message){if(!ok)throw new IllegalArgumentException(message);}
}
