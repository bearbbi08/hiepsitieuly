package core;

import com.google.gson.*;
import map.Map;
import map.Mob_in_map;
import java.io.IOException;
import java.nio.ByteBuffer;
import java.nio.channels.FileChannel;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.security.MessageDigest;
import java.util.*;

/** Per-map policy. Shared Mob templates are never modified. */
public final class MapAdminConfig {
    private static final Path FILE=Path.of("data","map_admin.json");
    private static final Gson JSON=new GsonBuilder().serializeNulls().disableHtmlEscaping().create();
    private record Key(int mapId,int mobId) { }
    private record Rule(Integer hp,Integer damage,Integer level,Integer respawnSeconds) { }
    private record Native(int hp,int damage,int level,int refresh) { }
    private static final Rule DEFAULT=new Rule(null,null,null,null);
    private static java.util.Map<Integer,Integer> vip=java.util.Map.of();
    private static java.util.Map<Key,Rule> mobs=java.util.Map.of();
    private static final java.util.Map<Mob_in_map,Native> originals=new IdentityHashMap<>();
    private static java.util.Map<Key,List<Mob_in_map>> groups=java.util.Map.of();
    private static String disk;
    private static boolean initialized;
    public record VipPolicy(int limit,String revision) { }
    private MapAdminConfig() { }
    public static int version(){return 1;}

    public static synchronized void initialize() throws IOException {
        originals.clear();java.util.Map<Key,List<Mob_in_map>> catalog=new TreeMap<>(Comparator.comparingInt(Key::mapId).thenComparingInt(Key::mobId));
        for(Map[] zones:Map.entrys)for(Map map:zones)if(map!=null&&map.mobs!=null)for(Mob_in_map mob:map.mobs)if(supported(mob)){
            originals.put(mob,new Native(mob.getMapRawHp(),mob.getMapRawDamage(),mob.level,mob.time_refresh));
            catalog.computeIfAbsent(new Key(map.map_id,mob.template.mob_id),k->new ArrayList<>()).add(mob);
        }
        groups=catalog;byte[] raw=read();java.util.Map<Integer,Integer> nextVip=new HashMap<>();java.util.Map<Key,Rule> nextMobs=new HashMap<>();
        try{
            if(raw!=null){
                JsonObject root=JsonParser.parseString(new String(raw,StandardCharsets.UTF_8)).getAsJsonObject();
                require(root.keySet().equals(Set.of("version","vip_limits","mobs"))&&number(root,"version",1,1)==1,"Cấu trúc cấu hình MAP không hợp lệ.");
                JsonArray v=array(root,"vip_limits",1000),m=array(root,"mobs",10000);
                for(JsonElement e:v){JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("map_id","limit")),"Trường lượt VIP không hợp lệ.");int id=number(o,"map_id",0,32767);validateVip(id);require(nextVip.put(id,number(o,"limit",0,1000))==null,"Trùng cấu hình VIP.");}
                for(JsonElement e:m){JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("map_id","mob_id","hp","damage","level","respawn_seconds")),"Trường thông số quái không hợp lệ.");Key key=new Key(number(o,"map_id",0,32767),number(o,"mob_id",0,32767));require(groups.containsKey(key),"Quái/map trong cấu hình không còn tồn tại.");require(nextMobs.put(key,parseRule(o))==null,"Trùng cấu hình quái/map.");}
            }
        }catch(RuntimeException e){throw new IOException("Không đọc được data/map_admin.json: "+e.getMessage(),e);}
        vip=java.util.Map.copyOf(nextVip);mobs=java.util.Map.copyOf(nextMobs);disk=hash(raw);initialized=true;
        for(Mob_in_map mob:originals.keySet()){apply(mob);mob.hp=mob.get_HpMax();}
    }
    private static boolean supported(Mob_in_map m){return m!=null&&m.template!=null&&!m.isBoss()&&!m.isMobCTruongHouse()&&!m.isBattlefieldFactionGuard()&&m.template.mob_id!=152&&!Map.is_map_chien_truong(m.map_id);}
    public static boolean hasVip(int id){Map[] zones=Map.get_map_by_id(id);return zones!=null&&zones.length>1&&zones[1]!=null&&zones[1].zone_id<zones[1].maxzone&&!Map.is_map_not_zone2((short)id);}
    public static synchronized VipPolicy policy(int id){ready();validateVip(id);return new VipPolicy(vip.getOrDefault(id,3),revision());}
    public static synchronized void validateVip(int id){require(hasVip(id),"Map này không có khu VIP (khu 2) theo source.");}
    public static synchronized void validateMob(int mapId,int mobId){ready();require(groups.containsKey(new Key(mapId,mobId)),"Không có quái thường này trong map đã chọn.");}
    public static void validateMobValues(JsonObject values){parseRule(values);}
    public static synchronized long deathDelay(Mob_in_map mob){
        Native n=originals.get(mob);if(!initialized||n==null)return Math.max(0,mob.time_refresh*1000L-1000);
        Rule r=mobs.getOrDefault(new Key(mob.map_id,mob.template.mob_id),DEFAULT);
        return r.respawnSeconds==null?Math.max(0,n.refresh*1000L-1000):r.respawnSeconds*1000L;
    }
    public static synchronized void apply(Mob_in_map mob){
        Native n=originals.get(mob);if(!initialized||n==null)return;
        Rule r=mobs.getOrDefault(new Key(mob.map_id,mob.template.mob_id),DEFAULT);
        mob.Set_hpMax(r.hp==null?n.hp:r.hp);mob.level=(short)(r.level==null?n.level:r.level);
        mob.setMapBaseDamage(r.level==null?n.damage:0);mob.setMapDamageOverride(r.damage);
        mob.time_refresh=r.respawnSeconds==null?n.refresh:r.respawnSeconds;
    }
    public static synchronized JsonObject snapshot(){
        ready();JsonObject out=new JsonObject();out.addProperty("revision",revision());out.addProperty("default_vip_limit",3);out.addProperty("max_mob_level",maxLevel());out.addProperty("daily_timezone","Asia/Ho_Chi_Minh");
        JsonArray maps=new JsonArray(),rows=new JsonArray();
        for(Map[] zones:Map.entrys){if(zones.length==0||zones[0]==null)continue;Map m=zones[0];JsonObject o=new JsonObject();o.addProperty("id",m.map_id);o.addProperty("name",m.name);o.addProperty("zones",m.maxzone);int online=0;for(Map z:zones)if(z!=null)online+=z.players.size();o.addProperty("online",online);o.addProperty("vip_supported",hasVip(m.map_id));o.addProperty("vip_limit",vip.getOrDefault((int)m.map_id,3));o.addProperty("vip_custom",vip.containsKey((int)m.map_id));maps.add(o);}
        for(var entry:groups.entrySet()){
            Key k=entry.getKey();List<Mob_in_map> slots=entry.getValue();Mob_in_map mob=slots.get(0);Native n=originals.get(mob);Rule r=mobs.getOrDefault(k,DEFAULT);JsonObject o=new JsonObject();o.addProperty("map_id",k.mapId);o.addProperty("mob_id",k.mobId);o.addProperty("name",mob.template.name);o.addProperty("slots",slots.size());o.addProperty("custom",mobs.containsKey(k));
            nullable(o,"hp",r.hp);nullable(o,"damage",r.damage);nullable(o,"level",r.level);nullable(o,"respawn_seconds",r.respawnSeconds);
            o.addProperty("original_hp",n.hp);o.addProperty("original_level",n.level);o.addProperty("original_respawn_seconds",Math.max(0,n.refresh-1));
            o.addProperty("next_hp",r.hp==null?n.hp:r.hp);o.addProperty("next_level",r.level==null?n.level:r.level);o.addProperty("next_respawn_seconds",r.respawnSeconds==null?Math.max(0,n.refresh-1):r.respawnSeconds);
            o.addProperty("current_hp_max",mob.getMapRawHp());o.addProperty("current_level",mob.level);nullable(o,"current_damage",mob.getMapDamageOverride());
            rows.add(o);
        }
        out.add("maps",maps);out.add("mobs",rows);return out;
    }
    public static synchronized void saveVip(int mapId,int limit,String expected)throws IOException{ready();validateVip(mapId);require(limit>=0&&limit<=1000,"Lượt VIP cần từ 0 đến 1000.");var next=new HashMap<>(vip);next.put(mapId,limit);save(next,mobs,expected);}
    public static synchronized void resetVip(int mapId,String expected)throws IOException{ready();validateVip(mapId);var next=new HashMap<>(vip);next.remove(mapId);save(next,mobs,expected);}
    public static synchronized void saveMob(int mapId,int mobId,JsonObject values,String expected)throws IOException{validateMob(mapId,mobId);var next=new HashMap<>(mobs);next.put(new Key(mapId,mobId),parseRule(values));save(vip,next,expected);}
    public static synchronized void resetMob(int mapId,int mobId,String expected)throws IOException{validateMob(mapId,mobId);var next=new HashMap<>(mobs);next.remove(new Key(mapId,mobId));save(vip,next,expected);}
    private static void save(java.util.Map<Integer,Integer> nextVip,java.util.Map<Key,Rule> nextMobs,String expected)throws IOException{
        require(revision().equals(expected),"Cấu hình MAP đã thay đổi. Tải lại trang trước khi lưu.");byte[] old=read();require(Objects.equals(disk,hash(old)),"File cấu hình MAP đã được sửa bên ngoài. Khởi động lại game để nạp file trước khi lưu.");
        if(nextVip.equals(vip)&&nextMobs.equals(mobs))return;
        byte[] data=JSON.toJson(encode(nextVip,nextMobs)).getBytes(StandardCharsets.UTF_8);
        if(old!=null){Path dir=Path.of("data","web_admin","backups");Files.createDirectories(dir);Files.write(dir.resolve("map_admin_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);}
        Files.createDirectories(FILE.getParent());Path temp=Files.createTempFile(FILE.getParent(),".map-admin-",".tmp");
        try{try(FileChannel c=FileChannel.open(temp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)){ByteBuffer b=ByteBuffer.wrap(data);while(b.hasRemaining())c.write(b);c.force(true);}try{Files.move(temp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING);}catch(AtomicMoveNotSupportedException e){Files.move(temp,FILE,StandardCopyOption.REPLACE_EXISTING);}}finally{Files.deleteIfExists(temp);}
        vip=java.util.Map.copyOf(nextVip);mobs=java.util.Map.copyOf(nextMobs);disk=hash(data);
    }
    private static Rule parseRule(JsonObject o){return new Rule(optional(o,"hp",1,2_000_000_000),optional(o,"damage",0,100_000_000),optional(o,"level",1,maxLevel()),optional(o,"respawn_seconds",1,86400));}
    private static JsonObject encode(java.util.Map<Integer,Integer> v,java.util.Map<Key,Rule> m){JsonObject o=new JsonObject();o.addProperty("version",1);JsonArray a=new JsonArray(),b=new JsonArray();for(int id:new TreeSet<>(v.keySet())){JsonObject r=new JsonObject();r.addProperty("map_id",id);r.addProperty("limit",v.get(id));a.add(r);}m.entrySet().stream().sorted(Comparator.comparingInt((java.util.Map.Entry<Key,Rule> e)->e.getKey().mapId).thenComparingInt(e->e.getKey().mobId)).forEach(e->{JsonObject r=new JsonObject();r.addProperty("map_id",e.getKey().mapId);r.addProperty("mob_id",e.getKey().mobId);nullable(r,"hp",e.getValue().hp);nullable(r,"damage",e.getValue().damage);nullable(r,"level",e.getValue().level);nullable(r,"respawn_seconds",e.getValue().respawnSeconds);b.add(r);});o.add("vip_limits",a);o.add("mobs",b);return o;}
    private static String revision(){return hash(JSON.toJson(encode(vip,mobs)).getBytes(StandardCharsets.UTF_8));}
    private static int maxLevel(){return Math.max(1,Math.min(139,Manager.gI().lvmax));}
    private static byte[] read()throws IOException{if(!Files.exists(FILE))return null;require(Files.size(FILE)<=2_097_152,"Cấu hình MAP quá lớn.");return Files.readAllBytes(FILE);}
    private static String hash(byte[] raw){try{return raw==null?"absent":HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(raw));}catch(Exception e){throw new IllegalStateException(e);}}
    private static JsonArray array(JsonObject o,String k,int max){require(o.has(k)&&o.get(k).isJsonArray()&&o.getAsJsonArray(k).size()<=max,"Danh sách MAP không hợp lệ.");return o.getAsJsonArray(k);}
    public static int number(JsonObject o,String k,int min,int max){JsonElement e=o.get(k);require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isNumber()&&e.getAsString().matches("[0-9]{1,10}"),"Trường "+k+" cần là số nguyên.");long n=e.getAsLong();require(n>=min&&n<=max,"Trường "+k+" ngoài giới hạn.");return (int)n;}
    private static Integer optional(JsonObject o,String k,int min,int max){require(o.has(k),"Thiếu trường "+k+".");return o.get(k).isJsonNull()?null:number(o,k,min,max);}
    private static void nullable(JsonObject o,String k,Integer v){if(v==null)o.add(k,JsonNull.INSTANCE);else o.addProperty(k,v);}
    private static void ready(){require(initialized,"Cấu hình MAP chưa sẵn sàng.");}
    private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
