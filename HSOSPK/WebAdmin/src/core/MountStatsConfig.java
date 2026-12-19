package core;
import client.Player;
import com.google.gson.*;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.util.*;

/** Native mount bonuses and optional owner attributes. Percent bonuses are basis points. */
public final class MountStatsConfig {
 private static final Path FILE=Path.of("data","mount_stats.json");
 private static final Gson JSON=new GsonBuilder().disableHtmlEscaping().create();
 public static final List<String> BONUSES=List.of("hp_bp","def_bp","damage_bp","mp_regen_bp","gold_bp","extra_hit_chance_bp","extra_hit_damage_bp");
 private static final Map<String,JsonObject> DEFAULTS=defaults();
 private static volatile Map<String,JsonObject> overrides=Map.of();
 private static volatile boolean initialized;private static String disk;
 private MountStatsConfig(){}public static int version(){return 1;}public static int percentLimitsVersion(){return 2;}
 private static Map<String,JsonObject> defaults(){
  Map<String,JsonObject> out=new LinkedHashMap<>();for(int t=0;t<14;t++)add(out,t,-1);
  add(out,15,106);add(out,17,111);for(int id:new int[]{69,107,114,115,116,121})add(out,20,id);add(out,22,117);add(out,22,145);return Collections.unmodifiableMap(out);
 }
 private static void add(Map<String,JsonObject> out,int t,int h){
  JsonObject o=new JsonObject();o.addProperty("key",t+":"+h);o.addProperty("type",t);o.addProperty("horse",h);for(String k:BONUSES)o.addProperty(k,0);
  if(t==11||t==12||t==13||t==20&&(h==114||h==121))o.addProperty("hp_bp",1000);
  if(t==2||t==15&&h==106)o.addProperty("def_bp",2000);else if(t==3||t==5||t==17&&h==111||t==20&&h==115)o.addProperty("def_bp",1000);else if(t==22&&h==117||t==20&&(h==114||h==116))o.addProperty("def_bp",1500);
  if(t==3)o.addProperty("damage_bp",2000);else if(t==5)o.addProperty("damage_bp",4000);else if(t==11||t==12)o.addProperty("damage_bp",1000);else if(t==20&&h==114||t==22&&h==117)o.addProperty("damage_bp",1500);else if(t==20&&h==116)o.addProperty("damage_bp",3500);
  if(t==1||t>=6&&t<=10||t==13||t==20&&(h==69||h==115||h==121))o.addProperty("mp_regen_bp",2000);else if(t==15&&h==106||t==20&&h==114)o.addProperty("mp_regen_bp",1000);
  if(t==4)o.addProperty("gold_bp",500);if(t==10)o.addProperty("extra_hit_chance_bp",1000);o.addProperty("extra_hit_damage_bp",500);
  o.addProperty("mp_interval_ms",10000);o.addProperty("can_attack",t!=0);o.add("options",new JsonArray());out.put(t+":"+h,o);
 }
 public static String key(Player p){return p.type_use_mount+":"+(p.type_use_mount<14?-1:p.id_horse);}
 private static JsonObject profile(Player p){ready();String k=key(p);return overrides.getOrDefault(k,DEFAULTS.get(k));}
 public static int bonus(Player p,String k){JsonObject o=profile(p);return o==null?0:o.get(k).getAsInt();}
 public static boolean canAttack(Player p){JsonObject o=profile(p);return o==null||o.get("can_attack").getAsBoolean();}
 public static long option(Player p,int id){JsonObject o=profile(p);if(o!=null)for(JsonElement e:o.getAsJsonArray("options")){JsonArray r=e.getAsJsonArray();if(r.get(0).getAsInt()==(id&255))return r.get(1).getAsLong();}return 0;}
 private static JsonObject validated(String key,JsonObject data){
  AssetEditor.require(DEFAULTS.containsKey(key),"Loại thú cưỡi không tồn tại.");JsonObject o=DEFAULTS.get(key).deepCopy();
  for(String k:BONUSES)o.addProperty(k,AssetEditor.integer(data,k,0,2_000_000_000));
  o.addProperty("mp_interval_ms",AssetEditor.integer(data,"mp_interval_ms",1000,3600000));o.addProperty("can_attack",AssetEditor.bool(data,"can_attack"));o.add("options",AssetEditor.options(data.get("options"),false));return o;
 }
 public static synchronized void initialize()throws IOException{
  byte[] raw=read();Map<String,JsonObject> next=new TreeMap<>();try{if(raw!=null){
   JsonObject root=JsonParser.parseString(new String(raw,StandardCharsets.UTF_8)).getAsJsonObject();AssetEditor.require(root.keySet().equals(Set.of("version","profiles"))&&AssetEditor.integer(root,"version",1,1)==1,"Phiên bản cấu hình thú cưỡi không hợp lệ.");
   JsonArray rows=root.getAsJsonArray("profiles");AssetEditor.require(rows!=null&&rows.size()<=DEFAULTS.size(),"Danh sách thú cưỡi không hợp lệ.");
   for(JsonElement e:rows){JsonObject row=e.getAsJsonObject();String key=AssetEditor.text(row,"key",20);AssetEditor.require(!next.containsKey(key),"Thú cưỡi bị trùng.");next.put(key,validated(key,row));}
  }}catch(RuntimeException e){throw new IOException("Không đọc được data/mount_stats.json: "+e.getMessage(),e);}
  overrides=Map.copyOf(next);disk=AssetEditor.hash(raw);initialized=true;
 }
 private static void ready(){if(!initialized)try{initialize();}catch(IOException e){throw new IllegalStateException("Không đọc được cấu hình thú cưỡi.",e);}}
 private static JsonObject encode(Map<String,JsonObject> values){JsonObject out=new JsonObject();out.addProperty("version",1);JsonArray rows=new JsonArray();new TreeMap<>(values).values().forEach(rows::add);out.add("profiles",rows);return out;}
 public static synchronized String revision(){ready();return AssetEditor.hash(JSON.toJson(encode(overrides)).getBytes(StandardCharsets.UTF_8));}
 public static synchronized void save(String key,JsonObject data,String expected)throws IOException{
  ready();AssetEditor.require(revision().equals(expected),"Cấu hình thú cưỡi đã thay đổi. Tải lại trước khi lưu.");AssetEditor.require(Objects.equals(disk,AssetEditor.hash(read())),"File thú cưỡi đã được sửa ngoài admin. Restart để nạp lại.");AssetEditor.require(DEFAULTS.containsKey(key),"Loại thú cưỡi không tồn tại.");
  Map<String,JsonObject> next=new TreeMap<>(overrides);if(data==null)next.remove(key);else next.put(key,validated(key,data));byte[] raw=JSON.toJson(encode(next)).getBytes(StandardCharsets.UTF_8);Files.createDirectories(FILE.getParent());
  if(Files.exists(FILE)){Path backups=Path.of("data","web_admin","backups");Files.createDirectories(backups);Files.copy(FILE,backups.resolve("mount_stats-"+System.currentTimeMillis()+"-"+UUID.randomUUID()+".json"));}
  Path tmp=Files.createTempFile(FILE.getParent(),"mount-stats-",".tmp");try{try(var channel=java.nio.channels.FileChannel.open(tmp,StandardOpenOption.WRITE)){var b=java.nio.ByteBuffer.wrap(raw);while(b.hasRemaining())channel.write(b);channel.force(true);}Files.move(tmp,FILE,StandardCopyOption.REPLACE_EXISTING,StandardCopyOption.ATOMIC_MOVE);}finally{Files.deleteIfExists(tmp);}
  overrides=Map.copyOf(next);disk=AssetEditor.hash(raw);
 }
 public static synchronized JsonObject snapshot(){ready();JsonObject out=new JsonObject();out.addProperty("revision",revision());JsonArray rows=new JsonArray();for(var e:DEFAULTS.entrySet()){JsonObject row=overrides.getOrDefault(e.getKey(),e.getValue()).deepCopy();row.addProperty("name",nativeName(row.get("type").getAsInt(),row.get("horse").getAsInt()));row.addProperty("custom",overrides.containsKey(e.getKey()));rows.add(row);}out.add("rows",rows);out.add("catalog",AssetEditor.catalog());return out;}
 private static String nativeName(int t,int h){int id=t>=0&&t<=4?62+t:switch(t){case 5->124;case 6->146;case 7->159;case 8->160;case 9->161;case 10->163;case 11->222;case 12->246;case 13->250;case 15->269;case 17->275;case 20->switch(h){case 69->251;case 107->271;case 114->279;case 115->281;case 116->294;case 121->301;default->-1;};case 22->h==117?299:h==145?323:-1;default->-1;};if(id>=0&&id<template.ItemTemplate4.item.size())return template.ItemTemplate4.item.get(id).getName();return "Thú cưỡi loại "+t+" / ID "+h;}
 private static byte[] read()throws IOException{if(!Files.exists(FILE))return null;if(!Files.isRegularFile(FILE)||Files.size(FILE)>262144)throw new IOException("File thú cưỡi không hợp lệ hoặc quá lớn.");return Files.readAllBytes(FILE);}
}
