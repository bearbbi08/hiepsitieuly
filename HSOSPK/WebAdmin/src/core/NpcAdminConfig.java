package core;
import com.google.gson.*;
import map.Map;
import template.*;
import java.io.*;
import java.nio.ByteBuffer;
import java.nio.channels.FileChannel;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.security.MessageDigest;
import java.util.*;

/** Configuration is data only; native visual assets and menus are reused. */
public final class NpcAdminConfig {
 private static final Gson JSON=new GsonBuilder().disableHtmlEscaping().serializeNulls().create();
 private static final Path FILE=Path.of("data/npc_admin.json");
 private static final java.util.Map<String,Raw> base=new TreeMap<>();
 private static final java.util.Map<Integer,Raw> appearances=new TreeMap<>();
 private static final java.util.Map<String,Set<String>> originalNames=new HashMap<>();
 private record Availability(java.util.Map<String,String> npcs, java.util.Map<String,String> quests) {
  private static Availability empty() { return new Availability(new TreeMap<>(), new TreeMap<>()); }
 }
 private static final Set<String> NPC_FIELDS=Set.of("map_id","npc_id","custom","appearance_id","name","title","speech","x","y","enabled","mode","menus");
 private static JsonObject root=empty();
 private static Availability unavailable=Availability.empty();
 private static String disk;
 private static String loadError;
 private static boolean ready;
 public static final java.util.Map<String,Integer> FEATURES=java.util.Map.of("anna",-44,"amanda",-99,"hammer",-5,"mage",-36,"zulu",-8,"doubar",-4,"travel",-10);
 public record Raw(String name,String title,byte id,byte skin,short x,short y,byte a,byte b,byte c,byte d,String speech,byte e,byte f){
  public Raw edit(JsonObject n){return new Raw(text(n,"name",80),text(n,"title",80,true),(byte)num(n,"npc_id",-128,-1),skin,(short)num(n,"x",0,32767),(short)num(n,"y",0,32767),a,b,c,d,text(n,"speech",500,true),e,f);}
  public NpcTemplate template(){NpcTemplate n=new NpcTemplate();n.id=id;n.name=name;n.x=x;n.y=y;return n;}
 }
 private NpcAdminConfig(){}public static int version(){return 4;}public static String key(int map,int id){return map+":"+id;}
 public static List<Raw> decode(byte[] bytes)throws IOException{List<Raw> rows=new ArrayList<>();try(DataInputStream d=new DataInputStream(new ByteArrayInputStream(bytes))){int count=d.readUnsignedByte();if(count>127)throw new IOException("NPC count");for(int i=0;i<count;i++)rows.add(new Raw(d.readUTF(),d.readUTF(),d.readByte(),d.readByte(),d.readShort(),d.readShort(),d.readByte(),d.readByte(),d.readByte(),d.readByte(),d.readUTF(),d.readByte(),d.readByte()));if(d.available()!=0)throw new IOException("NPC trailing data");}return rows;}
 public static byte[] encode(List<Raw> rows)throws IOException{ByteArrayOutputStream b=new ByteArrayOutputStream();try(DataOutputStream d=new DataOutputStream(b)){d.writeByte(rows.size());for(Raw n:rows){d.writeUTF(n.name);d.writeUTF(n.title);d.writeByte(n.id);d.writeByte(n.skin);d.writeShort(n.x);d.writeShort(n.y);d.writeByte(n.a);d.writeByte(n.b);d.writeByte(n.c);d.writeByte(n.d);d.writeUTF(n.speech);d.writeByte(n.e);d.writeByte(n.f);}}return b.toByteArray();}
 public static synchronized void initialize() throws IOException {
  base.clear();
  appearances.clear();
  originalNames.clear();
  int event = Manager.gI().event;
  java.util.Map<Path,List<Raw>> files = new HashMap<>();
  for (Map[] zones : Map.entrys) {
   Map map = zones[0];
   for (Raw npc : layout(map, event, files)) {
    base.putIfAbsent(key(map.map_id, npc.id), npc);
    appearances.putIfAbsent((int) npc.id, npc);
   }
   if (map.map_id == 1) {
    // These are the three layouts the game client actually receives for map 1.
    for (int variant : new int[]{0, 1, 4}) {
     for (Raw npc : layout(map, variant, files)) {
      originalNames.computeIfAbsent(key(map.map_id, npc.id), ignored -> new HashSet<>()).add(npc.name.trim());
     }
    }
   }
  }
  loadError = null;
  try {
   byte[] bytes = read();
   JsonObject stored = bytes == null ? empty() : JsonParser.parseString(new String(bytes, StandardCharsets.UTF_8)).getAsJsonObject();
   unavailable = validate(stored);
   root = stored;
   disk = hash(bytes);
   if (!unavailable.npcs.isEmpty() || !unavailable.quests.isEmpty()) {
    System.err.println("Sự kiện " + event + ": tạm ngưng " + unavailable.npcs.size()
        + " cấu hình NPC và " + unavailable.quests.size() + " nhiệm vụ. Xem lý do trong NPC & Nhiệm vụ.");
   }
  } catch (IOException | RuntimeException error) {
   // This file is an optional overlay. Keep original NPCs playable and leave the file intact for recovery.
   root = empty();
   unavailable = Availability.empty();
   disk = null;
   loadError = "Chưa nạp được data/npc_admin.json. Game dùng NPC gốc. Kiểm tra nhật ký, sửa hoặc khôi phục bản sao NPC rồi khởi động lại để mở chỉnh sửa.";
   System.err.println("Không nạp được data/npc_admin.json. Game chạy với NPC gốc. " + error.getMessage());
  }
  ready = true;
 }

 private static List<Raw> layout(Map map, int event, java.util.Map<Path,List<Raw>> files) {
  Path directory = Path.of("data", "npc");
  if (map.isMapLangPhuSuong() || map.map_id == 135) {
   directory = directory.resolve("langphusuong");
  } else if (map.map_id == 1 && (event == 1 || event == 4)) {
   directory = directory.resolve("event" + event);
  }
  java.util.Map<Integer,Raw> rows = new LinkedHashMap<>();
  for (String name : map.npc_name_data) {
   for (Raw raw : files.computeIfAbsent(directory.resolve(name), NpcAdminConfig::readCatalog)) {
    if (raw.id < 0) rows.putIfAbsent((int) raw.id, raw);
   }
  }
  return new ArrayList<>(rows.values());
 }

 private static List<Raw> readCatalog(Path path) {
  if (!Files.isRegularFile(path)) return List.of();
  try {
   return decode(Files.readAllBytes(path));
  } catch (IOException unsupported) {
   System.err.println("NPC catalog giữ nguyên file không hỗ trợ: " + path);
   return List.of();
  }
 }

 public static synchronized String revision() {
  require(ready, "NPC chưa sẵn sàng.");
  return hash(JSON.toJson(root).getBytes(StandardCharsets.UTF_8));
 }

 private static JsonObject configuredNpc(int map, int id) {
  for (JsonElement entry : root.getAsJsonArray("npcs")) {
   JsonObject npc = entry.getAsJsonObject();
   if (npc.get("map_id").getAsInt() == map && npc.get("npc_id").getAsInt() == id) return npc;
  }
  return null;
 }

 public static synchronized JsonObject managed(int map, int id) {
  if (unavailable.npcs.containsKey(key(map,id))) return null;
  JsonObject npc = configuredNpc(map,id);
  return npc == null ? null : npc.deepCopy();
 }

 public static synchronized Raw effective(int map, int id) {
  String key = key(map,id);
  JsonObject npc = unavailable.npcs.containsKey(key) ? null : configuredNpc(map,id);
  if (npc == null) return base.get(key);
  if (!bool(npc,"enabled")) return null;
  Raw raw = bool(npc,"custom") ? appearances.get(num(npc,"appearance_id",-128,-1)) : base.get(key);
  return raw.edit(npc);
 }

 public static synchronized List<Raw> added(int map) {
  List<Raw> rows = new ArrayList<>();
  if (!ready) return rows;
  for (JsonElement entry : root.getAsJsonArray("npcs")) {
   JsonObject npc = entry.getAsJsonObject();
   int id = num(npc,"npc_id",-128,-1);
   if (num(npc,"map_id",0,32767) == map && bool(npc,"custom") && bool(npc,"enabled")
       && !unavailable.npcs.containsKey(key(map,id))) {
    rows.add(effective(map,id));
   }
  }
  return rows;
 }

 private static JsonObject configuredQuest(String id) {
  for (JsonElement entry : root.getAsJsonArray("quests")) {
   JsonObject quest = entry.getAsJsonObject();
   if (quest.get("id").getAsString().equals(id)) return quest;
  }
  return null;
 }

 public static synchronized JsonObject quest(String id) {
  if (unavailable.quests.containsKey(id)) return null;
  JsonObject quest = configuredQuest(id);
  return quest == null ? null : quest.deepCopy();
 }

 public static synchronized List<JsonObject> quests(int map, int npc) {
  List<JsonObject> available = new ArrayList<>();
  for (JsonElement entry : root.getAsJsonArray("quests")) {
   JsonObject q = entry.getAsJsonObject();
   if (bool(q,"enabled") && num(q,"npc_map",0,32767) == map && num(q,"npc_id",-128,-1) == npc
       && !unavailable.quests.containsKey(q.get("id").getAsString())) available.add(q.deepCopy());
  }
  return available;
 }

 public static synchronized JsonObject snapshot() {
  JsonObject out = new JsonObject();
  out.addProperty("revision", revision());
  out.addProperty("active_event", Manager.gI().event);
  if (loadError != null) out.addProperty("load_error", loadError);
  JsonArray maps = new JsonArray(), npcs = new JsonArray(), prototypes = new JsonArray(), targets = new JsonArray();
  java.util.Map<String,JsonObject> rows = new TreeMap<>();
  for (var entry : base.entrySet()) {
   int map = Integer.parseInt(entry.getKey().split(":",2)[0]);
   rows.put(entry.getKey(), defaults(map,entry.getValue()));
  }
  for (JsonElement entry : root.getAsJsonArray("npcs")) {
   JsonObject npc = entry.getAsJsonObject().deepCopy();
   String key = key(num(npc,"map_id",0,32767),num(npc,"npc_id",-128,-1));
   if (unavailable.npcs.containsKey(key)) {
    npc.addProperty("inactive_reason",unavailable.npcs.get(key));
    Raw original = base.get(key);
    if (original != null && !bool(npc,"custom") && originalNames.getOrDefault(key,Set.of()).size() > 1
        && seasonalName(npc,key) == null) {
     npc.addProperty("confirm_native_name",original.name.trim());
    }
   }
   rows.put(key,npc);
  }
  rows.values().forEach(npcs::add);
  for (var entry : appearances.entrySet()) {
   JsonObject prototype = new JsonObject();
   prototype.addProperty("id",entry.getKey());
   prototype.addProperty("name",entry.getValue().name);
   prototypes.add(prototype);
  }
  for (Map[] zones : Map.entrys) {
   Map map = zones[0];
   JsonObject row = new JsonObject();
   row.addProperty("id",map.map_id);
   row.addProperty("name",map.name);
   row.addProperty("width",map.mapW*24);
   row.addProperty("height",map.mapH*24);
   maps.add(row);
   Set<Integer> seen = new HashSet<>();
   for (map.Mob_in_map mob : map.mobs) {
    if (mob.isBoss() || mob.isMobCTruongHouse() || Map.is_map_chien_truong(map.map_id) || !seen.add((int) mob.template.mob_id)) continue;
    JsonObject target = new JsonObject();
    target.addProperty("map_id",map.map_id);
    target.addProperty("mob_id",mob.template.mob_id);
    target.addProperty("name",map.name+" · "+mob.template.name);
    targets.add(target);
   }
  }
  JsonArray quests = root.getAsJsonArray("quests").deepCopy();
  for (JsonElement entry : quests) {
   JsonObject q = entry.getAsJsonObject();
   String reason = unavailable.quests.get(q.get("id").getAsString());
   if (reason != null) q.addProperty("inactive_reason",reason);
  }
  out.add("recipe_presets",NpcQuestRecipe.presets());
  out.add("maps",maps);
  out.add("npcs",npcs);
  out.add("appearances",prototypes);
  out.add("targets",targets);
  out.add("quests",quests);
  return out;
 }

 public static synchronized void mutate(String action, JsonObject params) throws IOException {
  require(loadError == null,loadError);
  require(revision().equals(text(params,"revision",64)),"Cấu hình NPC đã thay đổi. Tải lại trang.");
  JsonObject next = root.deepCopy();
  String updatedNpc = "", updatedQuest = "";
  if (action.startsWith("npc_quest_")) {
   String id = text(params,"id",32);
   require(id.matches("[a-f0-9]{32}"),"Mã nhiệm vụ không hợp lệ.");
   JsonArray quests = next.getAsJsonArray("quests");
   JsonObject old = configuredQuest(id);
   if (action.equals("npc_quest_delete")) {
    require(old != null,"Nhiệm vụ không tồn tại.");
    remove(quests,"id",id);
   } else {
    JsonObject quest = params.getAsJsonObject("quest").deepCopy();
    require(text(quest,"id",32).equals(id),"Sai mã nhiệm vụ.");
    require(action.equals("npc_quest_create") ? old == null : old != null,"Nhiệm vụ không tồn tại hoặc trùng mã.");
    if (NpcQuestRecipe.eventFlow(quest)) {
     JsonObject npc = managed(num(quest,"npc_map",0,32767),num(quest,"npc_id",-128,-1));
     require(npc != null && bool(npc,"enabled") && text(npc,"mode",12).equals("custom") && questFunctions(npc),
         "Chọn NPC đang hiện và có chức năng Nhiệm vụ trong sự kiện này.");
    }
    remove(quests,"id",id);
    quests.add(quest);
    updatedQuest = id;
   }
  } else {
   int map = num(params,"map_id",0,32767), id = num(params,"npc_id",-128,-1);
   String key = key(map,id);
   JsonArray npcs = next.getAsJsonArray("npcs");
   JsonObject old = configuredNpc(map,id);
   Raw original = base.get(key);
   if (action.equals("npc_reset")) {
    require(old == null ? original != null : !bool(old,"custom"),"Chỉ khôi phục NPC gốc.");
    removeNpc(npcs,map,id);
   } else if (action.equals("npc_delete")) {
    require(old != null || original != null,"NPC không tồn tại.");
    for (JsonElement entry : next.getAsJsonArray("quests")) {
     JsonObject q = entry.getAsJsonObject();
     require(!key.equals(questNpc(q)),"Chuyển hoặc xóa các nhiệm vụ liên kết trước khi xóa NPC.");
    }
    removeNpc(npcs,map,id);
    if (original != null && (old == null || !bool(old,"custom") && !unavailable.npcs.containsKey(key))) {
     JsonObject n = defaults(map,original);
     bindOriginal(n,key,original);
     n.addProperty("enabled",false);
     npcs.add(n);
    }
   } else {
    JsonObject npc = params.getAsJsonObject("npc").deepCopy();
    require(num(npc,"map_id",0,32767) == map && num(npc,"npc_id",-128,-1) == id,"Sai NPC.");
    boolean custom = bool(npc,"custom");
    if (action.equals("npc_create")) {
     require(old == null && original == null && !originalNames.containsKey(key) && id >= -120 && id <= -105,
         "ID NPC mới cần còn trống trong mọi sự kiện, từ -120 đến -105.");
     require(custom,"NPC mới phải dùng mẫu ngoại hình.");
    } else {
     require(old != null || original != null,"NPC không tồn tại.");
     require(custom == (old == null ? original == null : bool(old,"custom")),"Không đổi loại NPC gốc/thêm mới.");
    }
    // A web request can only bind a configuration to the currently available original NPC.
    if (!custom && original != null) {
     String previousName = old == null ? null : seasonalName(old,key);
     require(previousName == null || previousName.equals(original.name.trim()),
         "Cấu hình thuộc NPC của sự kiện khác. Bật lại sự kiện đó để chỉnh sửa.");
     bindOriginal(npc,key,original);
    }
    removeNpc(npcs,map,id);
    npcs.add(npc);
    updatedNpc = key;
   }
  }
  Availability nextAvailability = validate(next);
  String reason = nextAvailability.npcs.get(updatedNpc);
  if (reason == null) reason = nextAvailability.quests.get(updatedQuest);
  if (reason != null) throw new IllegalArgumentException(reason);
  save(next);
  unavailable = nextAvailability;
 }

 private static void bindOriginal(JsonObject npc, String key, Raw original) {
  if (originalNames.getOrDefault(key,Set.of()).size() > 1) npc.addProperty("native_name",original.name.trim());
 }

 private static String seasonalName(JsonObject npc, String key) {
  if (npc.has("native_name")) return text(npc,"native_name",160,true);
  String savedName = text(npc,"name",80);
  Set<String> names = originalNames.getOrDefault(key,Set.of());
  return names.size() > 1 && names.contains(savedName) ? savedName : null;
 }

 private static Availability validate(JsonObject stored) {
  require(stored.keySet().equals(Set.of("version","npcs","quests")) && num(stored,"version",1,1) == 1,
      "Cấu trúc NPC không hợp lệ.");
  JsonArray npcs = stored.getAsJsonArray("npcs"), quests = stored.getAsJsonArray("quests");
  require(npcs.size() <= 500 && quests.size() <= 500,"Quá nhiều NPC/nhiệm vụ.");
  Availability unavailable = Availability.empty();
  Set<String> configured = new HashSet<>(), ids = new HashSet<>();
  for (JsonElement entry : npcs) {
   JsonObject npc = entry.getAsJsonObject();
   int map = num(npc,"map_id",0,32767), id = num(npc,"npc_id",-128,-1);
   String key = key(map,id);
   require(configured.add(key),"Trùng NPC/map.");
   String reason = validateNpc(npc,map,id);
   if (reason != null) unavailable.npcs.put(key,reason);
  }
  Set<String> known = new HashSet<>(base.keySet());
  known.addAll(configured);
  for (JsonElement entry : quests) {
   JsonObject q = entry.getAsJsonObject();
   String id = text(q,"id",32);
   require(id.matches("[a-f0-9]{32}") && ids.add(id),"Mã nhiệm vụ sai/trùng.");
   String reason = validateQuest(q,known,unavailable.npcs);
   if (reason != null) unavailable.quests.put(id,reason);
  }
  return unavailable;
 }

 private static String validateNpc(JsonObject npc, int map, int id) {
  boolean custom = bool(npc,"custom");
  int expected = NPC_FIELDS.size() + (npc.has("native_name") && !custom ? 1 : 0);
  require(npc.keySet().containsAll(NPC_FIELDS) && npc.size() == expected,"Trường NPC không hợp lệ.");
  require(!custom || id >= -120 && id <= -105,"ID NPC thêm mới cần từ -120 đến -105.");
  int appearance = num(npc,"appearance_id",-128,-1);
  text(npc,"name",80);
  text(npc,"title",80,true);
  text(npc,"speech",500,true);
  bool(npc,"enabled");
  String mode = text(npc,"mode",12);
  require(Set.of("inherit","custom","disabled").contains(mode) && (!custom || !mode.equals("inherit")),"Chế độ menu không hợp lệ.");

  String key = key(map,id);
  Raw original = base.get(key);
  Map[] zones = Map.get_map_by_id(map);
  int x = num(npc,"x",0,32767), y = num(npc,"y",0,32767);
  String chosenName = custom ? null : seasonalName(npc,key);
  String problem = null;
  if (zones == null) problem = "Map chứa NPC chưa có trong lần chạy này.";
  else if (x >= zones[0].mapW * 24 || y >= zones[0].mapH * 24) problem = "Tọa độ NPC vượt giới hạn map.";
  else if (custom && original != null) problem = "ID NPC thêm mới trùng với một NPC gốc của sự kiện hiện tại.";
  else if (custom && !appearances.containsKey(appearance)) problem = "Mẫu ngoại hình chưa có trong sự kiện hiện tại.";
  else if (!custom && original == null) problem = "NPC gốc chưa xuất hiện trong sự kiện hiện tại.";
  else if (!custom && chosenName != null && !chosenName.equals(original.name.trim())) {
   problem = "Cấu hình thuộc NPC của sự kiện khác.";
  } else if (!custom && chosenName == null && originalNames.getOrDefault(key,Set.of()).size() > 1) {
   problem = "ID có nhiều NPC theo mùa. Xác nhận NPC đang hiện trước khi dùng cấu hình cũ.";
  }

  JsonArray menus = npc.getAsJsonArray("menus");
  require(menus.size() <= 12,"Tối đa 12 chức năng.");
  for (JsonElement entry : menus) {
   String reason = validateMenu(entry.getAsJsonObject());
   if (problem == null) problem = reason;
  }
  return problem;
 }

 private static String validateMenu(JsonObject menu) {
  text(menu,"label",60);
  String kind = text(menu,"kind",20);
  require(Set.of("message","quests","quest_info","quest_contribute","quest_exchange","native","teleport").contains(kind),
      "Chức năng không hỗ trợ.");
  if (kind.equals("message")) text(menu,"text",500);
  if (kind.equals("native")) require(FEATURES.containsKey(text(menu,"feature",20)),"Menu gốc không hợp lệ.");
  if (kind.equals("teleport")) {
   int to = num(menu,"map_id",0,32767);
   Map[] destination = Map.get_map_by_id(to);
   int x = num(menu,"x",0,32767), y = num(menu,"y",0,32767);
   if (destination == null || Map.is_map_cant_save_site((short) to)) return "Map dịch chuyển hiện chưa dùng được.";
   if (x >= destination[0].mapW * 24 || y >= destination[0].mapH * 24) return "Tọa độ dịch chuyển vượt giới hạn map.";
  }
  return null;
 }

 private static String questNpc(JsonObject q) {
  return key(num(q,"npc_map",0,32767),num(q,"npc_id",-128,-1));
 }

 private static String validateQuest(JsonObject q, Set<String> known, java.util.Map<String,String> unavailableNpcs) {
  text(q,"title",80);
  text(q,"text",1000,true);
  String npc = questNpc(q);
  Map[] target = Map.get_map_by_id(num(q,"target_map",0,32767));
  int mob = num(q,"mob_id",0,32767);
  num(q,"quantity",1,100000);
  int min = num(q,"min_level",1,139);
  num(q,"max_level",min,139);
  require(Set.of("once","daily").contains(text(q,"mode",8)),"Kiểu nhiệm vụ không hợp lệ.");
  num(q,"daily_limit",1,100);
  num(q,"gold",0,1000000000);
  num(q,"gems",0,1000000);
  num(q,"coin",0,1000000000);
  int group = num(q,"item_group",0,7), item = num(q,"item_id",0,32767), qty = num(q,"item_qty",0,32000);
  require(group == 0 && qty == 0
      || group == 4 && qty > 0 && item < ItemTemplate4.item.size() && ItemTemplate4.item.get(item) != null
      || group == 7 && qty > 0 && item < ItemTemplate7.item.size() && ItemTemplate7.item.get(item) != null,
      "Phần thưởng vật phẩm không hợp lệ.");
  bool(q,"enabled");
  NpcQuestRecipe.validate(q);
  if (!known.contains(npc) || unavailableNpcs.containsKey(npc)) return "NPC giao nhiệm vụ đang tạm ngưng trong sự kiện này.";
  if (NpcQuestRecipe.isKill(q) && (target == null || Map.is_map_chien_truong(target[0].map_id)
      || Arrays.stream(target[0].mobs).noneMatch(m -> !m.isBoss() && !m.isMobCTruongHouse() && m.template.mob_id == mob))) {
   return "Quái mục tiêu chưa có trong map của lần chạy này.";
  }
  return null;
 }
 private static JsonObject defaults(int map,Raw raw){JsonObject n=new JsonObject();n.addProperty("map_id",map);n.addProperty("npc_id",raw.id);n.addProperty("custom",false);n.addProperty("appearance_id",raw.id);n.addProperty("name",raw.name);n.addProperty("title",raw.title);n.addProperty("speech",raw.speech);n.addProperty("x",raw.x);n.addProperty("y",raw.y);n.addProperty("enabled",true);n.addProperty("mode","inherit");n.add("menus",new JsonArray());return n;}
 public static boolean questFunctions(JsonObject npc){Set<String> kinds=new HashSet<>();for(JsonElement e:npc.getAsJsonArray("menus"))kinds.add(text(e.getAsJsonObject(),"kind",20));return kinds.contains("quests")||kinds.containsAll(Set.of("quest_info","quest_contribute","quest_exchange"));}
 private static JsonObject empty(){JsonObject n=new JsonObject();n.addProperty("version",1);n.add("npcs",new JsonArray());n.add("quests",new JsonArray());return n;}
 private static void remove(JsonArray a,String k,String v){for(int i=a.size()-1;i>=0;i--)if(a.get(i).getAsJsonObject().get(k).getAsString().equals(v))a.remove(i);}
 private static void removeNpc(JsonArray a,int map,int id){for(int i=a.size()-1;i>=0;i--){JsonObject n=a.get(i).getAsJsonObject();if(num(n,"map_id",0,32767)==map&&num(n,"npc_id",-128,-1)==id)a.remove(i);}}
 private static byte[] read()throws IOException{if(!Files.exists(FILE))return null;if(Files.size(FILE)>1048576)throw new IOException("NPC config too large");return Files.readAllBytes(FILE);}
 private static void save(JsonObject next)throws IOException{byte[] old=read();require(Objects.equals(disk,hash(old)),"File NPC đã sửa bên ngoài. Khởi động lại game trước khi lưu.");byte[] bytes=JSON.toJson(next).getBytes(StandardCharsets.UTF_8);require(bytes.length<=1048576,"Cấu hình NPC vượt 1 MB.");if(old!=null){Path dir=Path.of("data/web_admin/backups");Files.createDirectories(dir);Files.write(dir.resolve("npc_admin_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);}Files.createDirectories(FILE.getParent());Path tmp=Files.createTempFile(FILE.getParent(),".npc-admin-",".tmp");try{try(FileChannel f=FileChannel.open(tmp,StandardOpenOption.WRITE)){ByteBuffer b=ByteBuffer.wrap(bytes);while(b.hasRemaining())f.write(b);f.force(true);}try{Files.move(tmp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING);}catch(AtomicMoveNotSupportedException e){Files.move(tmp,FILE,StandardCopyOption.REPLACE_EXISTING);}}finally{Files.deleteIfExists(tmp);}root=next;disk=hash(bytes);}
 private static String hash(byte[] b){try{return b==null?"absent":HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(b));}catch(Exception e){throw new IllegalStateException(e);}}
 public static int num(JsonObject o,String k,int min,int max){JsonElement e=o.get(k);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isNumber()&&e.getAsString().matches("-?[0-9]{1,10}"),"Trường "+k+" cần số nguyên.");long n=e.getAsLong();require(n>=min&&n<=max,"Trường "+k+" ngoài giới hạn.");return(int)n;}
 public static String text(JsonObject o,String k,int max){return text(o,k,max,false);}public static String text(JsonObject o,String k,int max,boolean blank){JsonElement e=o.get(k);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isString(),"Thiếu trường "+k+".");String s=e.getAsString().trim();require((blank||!s.isEmpty())&&s.length()<=max,"Trường "+k+" không hợp lệ.");return s;}
 public static boolean bool(JsonObject o,String k){JsonElement e=o.get(k);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isBoolean(),"Trường "+k+" cần đúng/sai.");return e.getAsBoolean();}
 private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
