package core;

import client.Player;
import com.google.gson.*;
import event_daily.ChienTruong;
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

/** Battlefield instance overrides never modify shared mob/item templates. */
public final class BattleUnitConfig {
    private static final Path FILE=Path.of("data/battle_units.json");
    private static final Gson JSON=new GsonBuilder().serializeNulls().disableHtmlEscaping().create();
    private record Key(int map,int mob){}
    private record Native(int hp,int damage,int level,int refresh){}
    private record Unit(Integer hp,Integer damage,Integer level,Integer respawn){}
    public record Item(int group,int id){}
    public record Loot(String mode,int chanceBp,int quantity,List<Item> items){public Loot{items=List.copyOf(items);}public boolean legacy(){return mode.equals("legacy");}}
    private static final Unit DEFAULT=new Unit(null,null,null,null);
    private static final java.util.Map<Mob_in_map,Native> originals=new IdentityHashMap<>();
    private static java.util.Map<Key,List<Mob_in_map>> groups=java.util.Map.of();
    private static java.util.Map<Key,Unit> units=java.util.Map.of();
    private static java.util.Map<String,Loot> loots=java.util.Map.of();
    private static String disk;private static boolean initialized;
    private BattleUnitConfig(){}public static int version(){return 1;}
    public static String kind(Mob_in_map m){if(m==null||m.template==null||m.isBoss())return null;if(m.isBattlefieldFactionGuard())return "guard";if(m.isMobCTruongHouse()&&Set.of(54,56,58,60,61).contains((int)m.map_id))return "house";return null;}
    public static boolean equipment(int id){return id>=0&&id<=32767&&id<ItemTemplate3.item.size()&&ItemTemplate3.item.get(id)!=null&&!(id>=4587&&id<=4590)&&!(id>=4656&&id<=4675);}
    private static boolean valid(Item i){return i.group==3?equipment(i.id):i.group==4?i.id>=0&&i.id<ItemTemplate4.item.size()&&ItemTemplate4.item.get(i.id)!=null:i.group==7&&i.id>=0&&i.id<ItemTemplate7.item.size()&&ItemTemplate7.item.get(i.id)!=null;}
    private static Loot defaults(String source){List<Item> list=new ArrayList<>();if(source.equals("guard"))for(int id:new int[]{128,134,129,133,136,141})if(valid(new Item(7,id)))list.add(new Item(7,id));return new Loot("legacy",source.equals("guard")?1000:0,1,list);}
    public static synchronized Loot loot(String source){ready();source(source);return loots.getOrDefault(source,defaults(source));}
    public static List<Item> items(JsonElement raw){require(raw!=null&&raw.isJsonArray()&&raw.getAsJsonArray().size()<=100,"Chọn tối đa 100 loại vật phẩm.");List<Item> list=new ArrayList<>();Set<Item> seen=new HashSet<>();for(JsonElement e:raw.getAsJsonArray()){require(e.isJsonObject(),"Vật phẩm rơi không hợp lệ.");JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("group","id")),"Trường vật phẩm không hợp lệ.");Item i=new Item(NpcAdminConfig.num(o,"group",3,7),NpcAdminConfig.num(o,"id",0,32767));require(valid(i)&&seen.add(i),"Vật phẩm sai nhóm/ID, bị trùng hoặc là trang bị Tinh Tú/mề đay chưa hỗ trợ rơi trực tiếp.");list.add(i);}list.sort(Comparator.comparingInt(Item::group).thenComparingInt(Item::id));return List.copyOf(list);}
    private static Loot parseLoot(JsonObject o){String mode=NpcAdminConfig.text(o,"mode",10);require(Set.of("off","custom").contains(mode),"Chế độ lưu rơi không hợp lệ.");int chance=NpcAdminConfig.num(o,"chance_bp",0,10000),qty=NpcAdminConfig.num(o,"quantity",1,100);List<Item> list=items(o.get("items"));require(!mode.equals("custom")||!list.isEmpty(),"Tùy chỉnh cần ít nhất một vật phẩm.");require(qty==1||list.stream().noneMatch(i->i.group==3),"Trang bị rơi 1 món mỗi lượt; đặt số lượng 1 khi chọn nhóm trang bị.");return new Loot(mode,chance,qty,list);}
    private static Unit parseUnit(JsonObject o){require(o.keySet().equals(Set.of("hp","damage","level","respawn_seconds")),"Trường thông số lính/nhà không hợp lệ.");return new Unit(optional(o,"hp",1,2000000000),optional(o,"damage",0,100000000),optional(o,"level",1,maxLevel()),optional(o,"respawn_seconds",1,86400));}
    public static synchronized void initialize()throws IOException{
        originals.clear();java.util.Map<Key,List<Mob_in_map>> catalog=new TreeMap<>(Comparator.comparingInt(Key::map).thenComparingInt(Key::mob));
        for(Map[] zones:Map.entrys)for(Map map:zones)if(map!=null&&map.mobs!=null)for(Mob_in_map m:map.mobs)if(kind(m)!=null){originals.put(m,new Native(m.getMapRawHp(),m.getMapRawDamage(),m.level,m.time_refresh));catalog.computeIfAbsent(new Key(m.map_id,m.template.mob_id),k->new ArrayList<>()).add(m);}
        groups=catalog;byte[] raw=read();java.util.Map<Key,Unit> nextUnits=new HashMap<>();java.util.Map<String,Loot> nextLoots=new HashMap<>();
        try{if(raw!=null){JsonObject root=JsonParser.parseString(new String(raw,StandardCharsets.UTF_8)).getAsJsonObject();require(root.keySet().equals(Set.of("version","units","drops"))&&NpcAdminConfig.num(root,"version",1,1)==1,"Cấu trúc cấu hình chiến trường không hợp lệ.");JsonArray rows=root.getAsJsonArray("units"),drops=root.getAsJsonArray("drops");require(rows.size()<=100&&drops.size()<=2,"Quá nhiều cấu hình chiến trường.");for(JsonElement e:rows){JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("map_id","mob_id","values")),"Trường lính/nhà không hợp lệ.");Key key=new Key(NpcAdminConfig.num(o,"map_id",0,32767),NpcAdminConfig.num(o,"mob_id",0,32767));require(groups.containsKey(key)&&nextUnits.put(key,parseUnit(o.getAsJsonObject("values")))==null,"Không có hoặc trùng lính/nhà trong map.");}for(JsonElement e:drops){JsonObject o=e.getAsJsonObject();require(o.keySet().equals(Set.of("source","mode","chance_bp","quantity","items")),"Trường nguồn rơi không hợp lệ.");String source=NpcAdminConfig.text(o,"source",10);source(source);require(nextLoots.put(source,parseLoot(o))==null,"Trùng nguồn rơi chiến trường.");}}}catch(RuntimeException e){throw new IOException("Không đọc được data/battle_units.json: "+e.getMessage(),e);}
        units=java.util.Map.copyOf(nextUnits);loots=java.util.Map.copyOf(nextLoots);disk=hash(raw);initialized=true;
        for(Mob_in_map m:originals.keySet()){apply(m);m.hp=m.get_HpMax();}
    }
    public static synchronized void apply(Mob_in_map m){Native n=originals.get(m);if(!initialized||n==null)return;Unit r=units.getOrDefault(new Key(m.map_id,m.template.mob_id),DEFAULT);m.Set_hpMax(r.hp==null?n.hp:r.hp);m.level=(short)(r.level==null?n.level:r.level);m.setMapBaseDamage(r.level==null?n.damage:0);m.setBattleDamageOverride(r.damage);m.time_refresh=r.respawn==null?n.refresh:r.respawn+1;}
    public static synchronized long deathDelay(Mob_in_map m){Native n=originals.get(m);if(n==null)return Math.max(0,m.time_refresh*1000L-1000);Unit r=units.getOrDefault(new Key(m.map_id,m.template.mob_id),DEFAULT);return r.respawn==null?Math.max(0,n.refresh*1000L-1000):r.respawn*1000L;}
    public static synchronized long houseRespawnDelay(Mob_in_map m){Unit r=units.getOrDefault(new Key(m.map_id,m.template.mob_id),DEFAULT);return r.respawn==null?0:r.respawn*1000L;}
    public static synchronized void saveUnit(int map,int mob,JsonObject values,String revision)throws IOException{ready();Key key=new Key(map,mob);require(groups.containsKey(key),"Lính/nhà không thuộc danh mục chiến trường.");Unit r=values==null?DEFAULT:parseUnit(values);var next=new HashMap<>(units);if(r.equals(DEFAULT))next.remove(key);else next.put(key,r);save(next,loots,revision);}
    public static synchronized void saveLoot(String source,String mode,Integer chance,Integer quantity,List<Item> items,String revision)throws IOException{ready();source(source);require(Set.of("legacy","off","custom").contains(mode),"Chế độ rơi không hợp lệ.");var next=new HashMap<>(loots);if(mode.equals("legacy"))next.remove(source);else if(mode.equals("off")){Loot old=loot(source);next.put(source,new Loot("off",old.chanceBp,old.quantity,old.items));}else{require(chance!=null&&quantity!=null&&items!=null,"Thiếu tỷ lệ/số lượng/vật phẩm.");JsonObject o=new JsonObject();o.addProperty("mode",mode);o.addProperty("chance_bp",chance);o.addProperty("quantity",quantity);o.add("items",encodeItems(items));next.put(source,parseLoot(o));}save(units,next,revision);}
    private static void save(java.util.Map<Key,Unit> nextUnits,java.util.Map<String,Loot> nextLoots,String expected)throws IOException{
        require(revision().equals(expected),"Cấu hình lính/nhà hoặc rơi đồ đã thay đổi. Tải lại trang.");byte[] old=read();require(Objects.equals(disk,hash(old)),"File chiến trường đã sửa bên ngoài. Khởi động lại game trước khi lưu.");if(nextUnits.equals(units)&&nextLoots.equals(loots))return;byte[] bytes=JSON.toJson(encode(nextUnits,nextLoots)).getBytes(StandardCharsets.UTF_8);require(bytes.length<=65536,"Cấu hình chiến trường vượt 64 KB.");
        if(old!=null){Path backup=Path.of("data/web_admin/backups");Files.createDirectories(backup);Files.write(backup.resolve("battle_units_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);}
        Files.createDirectories(FILE.getParent());Path tmp=Files.createTempFile(FILE.getParent(),".battle-units-",".tmp");try{try(FileChannel c=FileChannel.open(tmp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)){ByteBuffer b=ByteBuffer.wrap(bytes);while(b.hasRemaining())c.write(b);c.force(true);}try{Files.move(tmp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING);}catch(AtomicMoveNotSupportedException e){Files.move(tmp,FILE,StandardCopyOption.REPLACE_EXISTING);}}finally{Files.deleteIfExists(tmp);}units=java.util.Map.copyOf(nextUnits);loots=java.util.Map.copyOf(nextLoots);disk=hash(bytes);
    }
    public static synchronized String revision(){ready();return hash(JSON.toJson(encode(units,loots)).getBytes(StandardCharsets.UTF_8));}
    public static synchronized JsonObject snapshot(){ready();JsonObject out=new JsonObject();out.addProperty("revision",revision());out.addProperty("max_level",maxLevel());out.addProperty("status",ChienTruong.gI().getStatus());JsonArray rows=new JsonArray(),drops=new JsonArray();for(var entry:groups.entrySet()){Key key=entry.getKey();Mob_in_map m=entry.getValue().get(0);Native n=originals.get(m);Unit r=units.getOrDefault(key,DEFAULT);JsonObject o=new JsonObject();o.addProperty("map_id",key.map);o.addProperty("mob_id",key.mob);o.addProperty("map_name",Map.get_map_by_id(key.map)[0].name);o.addProperty("name",m.template.name);o.addProperty("kind",kind(m));o.addProperty("slots",entry.getValue().size());o.addProperty("custom",units.containsKey(key));o.add("values",encodeUnit(r));o.addProperty("original_hp",n.hp);o.addProperty("original_level",n.level);o.addProperty("original_respawn_seconds",kind(m).equals("house")?0:Math.max(0,n.refresh-1));o.addProperty("next_hp",r.hp==null?n.hp:r.hp);o.addProperty("next_level",r.level==null?n.level:r.level);o.addProperty("current_hp",m.getMapRawHp());o.addProperty("current_level",m.level);nullable(o,"current_damage",m.getBattleDamageOverride());rows.add(o);}for(String source:List.of("guard","house")){Loot r=loot(source);JsonObject o=encodeLoot(source,r);o.addProperty("custom",loots.containsKey(source));o.addProperty("name",source.equals("guard")?"Lính đối phương":"Nhà đối phương");drops.add(o);}out.add("units",rows);out.add("drops",drops);return out;}
    public static void onKill(Map map,Mob_in_map m,MainObject actor)throws IOException{
        String source=kind(m);if(source==null||map==null||!(actor instanceof Player p)||!actor.isPlayer())return;Loot r=loot(source);if(!m.claimBattleLoot(r))return;
        if(r.legacy()){
            if(source.equals("guard")&&p.typepk!=m.typepk){MedalDropConfig.Rule old=MedalDropConfig.rule("battlefield");if(!old.legacy())MedalDropConfig.drop(old,map,m,p);else if(ThreadLocalRandom.current().nextInt(100)<10){int[] ids={128,134,129,133,136,141};LeaveItemMap.leave_item_by_type7(map,(short)ids[ThreadLocalRandom.current().nextInt(ids.length)],p,m.index,p.index);}}
            return;
        }
        if(!ChienTruong.gI().eligibleUnitLoot(p,m,map))return;
        Item i=choose(r,()->ThreadLocalRandom.current().nextInt(10000),n->ThreadLocalRandom.current().nextInt(n));if(i==null)return;
        if(i.group==3)LeaveItemMap.leave_battle_equipment(map,i.id,p,m.index);else if(i.group==4)LeaveItemMap.leave_item_by_type4(map,(short)i.id,p,m.index,p.index,r.quantity);else LeaveItemMap.leave_item_by_type7(map,(short)i.id,p,m.index,p.index,r.quantity);
    }
    static Item choose(Loot r,IntSupplier roll,IntUnaryOperator pick){if(!r.mode.equals("custom")||r.chanceBp==0)return null;if(r.chanceBp<10000&&roll.getAsInt()>=r.chanceBp)return null;return r.items.get(pick.applyAsInt(r.items.size()));}
    private static JsonObject encode(java.util.Map<Key,Unit> units,java.util.Map<String,Loot> drops){JsonObject root=new JsonObject();root.addProperty("version",1);JsonArray a=new JsonArray(),b=new JsonArray();units.entrySet().stream().sorted(Comparator.comparingInt((java.util.Map.Entry<Key,Unit> e)->e.getKey().map).thenComparingInt(e->e.getKey().mob)).forEach(e->{JsonObject o=new JsonObject();o.addProperty("map_id",e.getKey().map);o.addProperty("mob_id",e.getKey().mob);o.add("values",encodeUnit(e.getValue()));a.add(o);});for(String source:List.of("guard","house"))if(drops.containsKey(source))b.add(encodeLoot(source,drops.get(source)));root.add("units",a);root.add("drops",b);return root;}
    private static JsonObject encodeUnit(Unit r){JsonObject o=new JsonObject();nullable(o,"hp",r.hp);nullable(o,"damage",r.damage);nullable(o,"level",r.level);nullable(o,"respawn_seconds",r.respawn);return o;}
    private static JsonObject encodeLoot(String source,Loot r){JsonObject o=new JsonObject();o.addProperty("source",source);o.addProperty("mode",r.mode);o.addProperty("chance_bp",r.chanceBp);o.addProperty("quantity",r.quantity);o.add("items",encodeItems(r.items));return o;}
    private static JsonArray encodeItems(List<Item> items){JsonArray a=new JsonArray();for(Item i:items){JsonObject o=new JsonObject();o.addProperty("group",i.group);o.addProperty("id",i.id);a.add(o);}return a;}
    private static Integer optional(JsonObject o,String k,int min,int max){require(o.has(k),"Thiếu trường "+k);return o.get(k).isJsonNull()?null:NpcAdminConfig.num(o,k,min,max);}
    private static void nullable(JsonObject o,String k,Integer v){if(v==null)o.add(k,JsonNull.INSTANCE);else o.addProperty(k,v);}
    private static int maxLevel(){return Math.max(1,Math.min(139,Manager.gI().lvmax));}
    private static void source(String s){require(Set.of("guard","house").contains(s),"Nguồn rơi chiến trường không hợp lệ.");}
    private static byte[] read()throws IOException{if(!Files.exists(FILE,LinkOption.NOFOLLOW_LINKS))return null;if(!Files.isRegularFile(FILE,LinkOption.NOFOLLOW_LINKS))throw new IOException("data/battle_units.json phải là file thường.");try(InputStream in=Files.newInputStream(FILE)){byte[] b=in.readNBytes(65537);if(b.length>65536)throw new IOException("Cấu hình chiến trường vượt 64 KB.");return b;}}
    private static String hash(byte[] b){if(b==null)return "missing";try{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(b));}catch(Exception e){throw new IllegalStateException(e);}}
    private static void ready(){require(initialized,"Chưa nạp cấu hình lính/nhà chiến trường.");}private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
