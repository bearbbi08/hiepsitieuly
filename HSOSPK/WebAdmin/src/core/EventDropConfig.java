package core;

import client.Player;
import com.google.gson.*;
import map.Map;
import map.Mob_in_map;
import map.LeaveItemMap;
import template.*;
import java.io.*;
import java.nio.ByteBuffer;
import java.nio.channels.FileChannel;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.security.MessageDigest;
import java.util.*;
import java.util.concurrent.ThreadLocalRandom;
import java.util.function.IntSupplier;
import java.util.function.IntUnaryOperator;

/** Per-event ordinary-monster loot. An immutable rule is captured once per death. */
public final class EventDropConfig {
 private static final Gson JSON=new GsonBuilder().disableHtmlEscaping().create();
 private static final Path FILE=Path.of("data/event_drops.json");
 private static final String[] NAMES={"Không có sự kiện","Giáng Sinh","Sự kiện Hè","Vu Lan","Tết Nguyên Đán","Trung Thu","Halloween"};
 private static volatile java.util.Map<Integer,Rule> overrides=java.util.Map.of();
 private static volatile boolean initialized;private static String disk;
 public record Item(int group,int id){}
 public record Rule(String mode,int chanceBp,int quantity,List<Item> items){public Rule{items=List.copyOf(items);}public boolean legacy(){return mode.equals("legacy");}}
 private EventDropConfig(){}public static int version(){return 1;}
 public static Rule rule(int event){ready();return overrides.getOrDefault(event,defaults(event));}
 private static Rule defaults(int event){return new Rule("legacy",event==3?1000:2000,1,recommended(event));}
 private static List<Item> recommended(int event){int[] ids=switch(event){
  case 1->new int[]{118,119,120,121,122,153,154,155,156};
  case 2->new int[]{254,255,256,257,258};
  case 3->new int[]{303,304,306};
  case 4->new int[]{28,29,30,89,128,129,184,185,186,187,188,189,190,191,259};
  case 5->new int[]{29,30,33,89,129,172};
  case 6->new int[]{95,96,97,98,99,100,102,103,104,111};
  default->new int[]{};};List<Item> list=new ArrayList<>();for(int id:ids)if(valid(4,id))list.add(new Item(4,id));return List.copyOf(list);}
 private static boolean valid(int group,int id){if(id<0||id>32767)return false;return group==4?id<ItemTemplate4.item.size()&&ItemTemplate4.item.get(id)!=null&&ItemTemplate4.item.get(id).getName()!=null:group==7&&id<ItemTemplate7.item.size()&&ItemTemplate7.item.get(id)!=null&&ItemTemplate7.item.get(id).getName()!=null;}
 public static List<Item> items(JsonElement raw){require(raw!=null&&raw.isJsonArray()&&raw.getAsJsonArray().size()<=100,"Chọn tối đa 100 loại vật phẩm.");List<Item> out=new ArrayList<>();Set<Item> seen=new HashSet<>();for(JsonElement e:raw.getAsJsonArray()){require(e.isJsonObject(),"Vật phẩm rơi không hợp lệ.");JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("group","id")),"Trường vật phẩm rơi không hợp lệ.");Item i=new Item(NpcAdminConfig.num(o,"group",4,7),NpcAdminConfig.num(o,"id",0,32767));require(valid(i.group,i.id)&&seen.add(i),"Vật phẩm không tồn tại, sai nhóm 4/7 hoặc bị trùng.");out.add(i);}out.sort(Comparator.comparingInt(Item::group).thenComparingInt(Item::id));return List.copyOf(out);}
 private static Rule custom(String mode,int chance,int quantity,List<Item> items){require(mode.equals("custom")||mode.equals("off"),"Chế độ rơi không hợp lệ.");require(chance>=0&&chance<=10000&&quantity>=1&&quantity<=100,"Tỷ lệ/số lượng ngoài giới hạn.");require(items!=null&&items.size()<=100&&(!mode.equals("custom")||!items.isEmpty()),"Tùy chỉnh cần chọn 1–100 loại vật phẩm.");Set<Item> seen=new HashSet<>();for(Item i:items)require(i!=null&&valid(i.group,i.id)&&seen.add(i),"Vật phẩm không hợp lệ hoặc trùng.");return new Rule(mode,chance,quantity,items);}
 public static synchronized void initialize()throws IOException{byte[] bytes=read();java.util.Map<Integer,Rule> next=new TreeMap<>();try{if(bytes!=null){JsonObject root=JsonParser.parseString(new String(bytes,StandardCharsets.UTF_8)).getAsJsonObject();require(root.keySet().equals(Set.of("version","rules"))&&NpcAdminConfig.num(root,"version",1,1)==1,"Cấu trúc cấu hình rơi sự kiện không hợp lệ.");JsonArray rows=root.getAsJsonArray("rules");require(rows.size()<=6,"Quá nhiều cấu hình sự kiện.");for(JsonElement e:rows){JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("event_id","mode","chance_bp","quantity","items")),"Trường cấu hình sự kiện không hợp lệ.");int id=NpcAdminConfig.num(o,"event_id",1,6);Rule r=custom(NpcAdminConfig.text(o,"mode",10),NpcAdminConfig.num(o,"chance_bp",0,10000),NpcAdminConfig.num(o,"quantity",1,100),items(o.get("items")));require(next.put(id,r)==null,"Trùng sự kiện trong cấu hình.");}}}catch(RuntimeException e){throw new IOException("Không đọc được data/event_drops.json: "+e.getMessage(),e);}overrides=Collections.unmodifiableMap(next);disk=hash(bytes);initialized=true;}
 public static synchronized String revision(){ready();return hash(JSON.toJson(encode(overrides)).getBytes(StandardCharsets.UTF_8));}
 public static synchronized JsonObject snapshot(){ready();JsonObject out=new JsonObject();out.addProperty("revision",revision());out.addProperty("active_event",Manager.gI().event);JsonArray events=new JsonArray();for(int id=1;id<=6;id++){Rule r=rule(id);JsonObject o=encodeRule(id,r);o.addProperty("name",NAMES[id]);o.addProperty("custom",overrides.containsKey(id));o.add("recommended",encodeItems(recommended(id)));events.add(o);}out.add("events",events);JsonArray catalog=new JsonArray();for(int group:new int[]{4,7}){int size=group==4?ItemTemplate4.item.size():ItemTemplate7.item.size();for(int id=0;id<size&&id<=32767;id++)if(valid(group,id)){JsonObject o=new JsonObject();o.addProperty("group",group);o.addProperty("id",id);o.addProperty("name",group==4?ItemTemplate4.item.get(id).getName():ItemTemplate7.item.get(id).getName());catalog.add(o);}}out.add("items",catalog);return out;}
 public static synchronized void save(int event,String mode,Integer chance,Integer quantity,List<Item> items,String expected)throws IOException{ready();require(event>=1&&event<=6,"Sự kiện phải có ID 1–6.");require(Set.of("legacy","off","custom").contains(mode),"Chế độ rơi không hợp lệ.");require(revision().equals(expected),"Cấu hình rơi sự kiện đã thay đổi. Tải lại trang.");Rule r=null;if(mode.equals("custom")){require(chance!=null&&quantity!=null,"Thiếu tỷ lệ/số lượng.");r=custom(mode,chance,quantity,items);}else if(mode.equals("off")){Rule old=rule(event);r=new Rule("off",old.chanceBp,old.quantity,old.items);}java.util.Map<Integer,Rule> next=new TreeMap<>(overrides);if(r==null)next.remove(event);else next.put(event,r);byte[] old=read();require(Objects.equals(disk,hash(old)),"File rơi sự kiện đã sửa bên ngoài. Khởi động lại game trước khi lưu.");if(next.equals(overrides))return;byte[] bytes=JSON.toJson(encode(next)).getBytes(StandardCharsets.UTF_8);require(bytes.length<=65536,"Cấu hình rơi sự kiện vượt 64 KB.");if(old!=null){Path backups=Path.of("data/web_admin/backups");Files.createDirectories(backups);Files.write(backups.resolve("event_drops_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);}Files.createDirectories(FILE.getParent());Path tmp=Files.createTempFile(FILE.getParent(),".event-drops-",".tmp");try{try(FileChannel c=FileChannel.open(tmp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)){ByteBuffer b=ByteBuffer.wrap(bytes);while(b.hasRemaining())c.write(b);c.force(true);}try{Files.move(tmp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING);}catch(AtomicMoveNotSupportedException e){Files.move(tmp,FILE,StandardCopyOption.REPLACE_EXISTING);}}finally{Files.deleteIfExists(tmp);}overrides=Collections.unmodifiableMap(next);disk=hash(bytes);}
 static Item choose(Rule rule,IntSupplier roll,IntUnaryOperator pick){if(!rule.mode.equals("custom")||rule.chanceBp==0)return null;if(rule.chanceBp<10000&&roll.getAsInt()>=rule.chanceBp)return null;return rule.items.get(pick.applyAsInt(rule.items.size()));}
 public static boolean eligible(Map map,Mob_in_map mob,MainObject actor){return map!=null&&mob!=null&&actor instanceof Player p&&p.isOwner&&!p.isSquire&&p.map==map&&!mob.isBoss()&&!mob.isMobCTruongHouse()&&!mob.isBattlefieldFactionGuard()&&!map.isMapChiemThanh()&&!Map.is_map_chien_truong(map.map_id)&&!(mob.template.mob_id>=167&&mob.template.mob_id<=172)&&Math.abs(mob.level-p.level)<=5;}
 public static void drop(Rule rule,Map map,Mob_in_map mob,MainObject actor)throws IOException{if(Manager.gI().event<1||Manager.gI().event>6||!eligible(map,mob,actor))return;Item item=choose(rule,()->ThreadLocalRandom.current().nextInt(10000),n->ThreadLocalRandom.current().nextInt(n));if(item==null)return;Player p=(Player)actor;if(item.group==4)LeaveItemMap.leave_item_by_type4(map,(short)item.id,p,mob.index,p.index,rule.quantity);else LeaveItemMap.leave_item_by_type7(map,(short)item.id,p,mob.index,p.index,rule.quantity);}
 private static JsonArray encodeItems(List<Item> items){JsonArray rows=new JsonArray();for(Item i:items){JsonObject o=new JsonObject();o.addProperty("group",i.group);o.addProperty("id",i.id);rows.add(o);}return rows;}
 private static JsonObject encodeRule(int id,Rule r){JsonObject o=new JsonObject();o.addProperty("event_id",id);o.addProperty("mode",r.mode);o.addProperty("chance_bp",r.chanceBp);o.addProperty("quantity",r.quantity);o.add("items",encodeItems(r.items));return o;}
 private static JsonObject encode(java.util.Map<Integer,Rule> data){JsonObject root=new JsonObject();root.addProperty("version",1);JsonArray rows=new JsonArray();for(int id=1;id<=6;id++)if(data.containsKey(id))rows.add(encodeRule(id,data.get(id)));root.add("rules",rows);return root;}
 private static byte[] read()throws IOException{if(!Files.exists(FILE,LinkOption.NOFOLLOW_LINKS))return null;if(!Files.isRegularFile(FILE,LinkOption.NOFOLLOW_LINKS))throw new IOException("data/event_drops.json phải là file thường.");try(InputStream in=Files.newInputStream(FILE)){byte[] b=in.readNBytes(65537);if(b.length>65536)throw new IOException("Cấu hình rơi sự kiện vượt 64 KB.");return b;}}
 private static String hash(byte[] b){if(b==null)return "missing";try{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(b));}catch(Exception e){throw new IllegalStateException(e);}}
 private static void ready(){require(initialized,"Chưa nạp cấu hình rơi sự kiện.");}private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
