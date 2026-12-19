package BossHDL;

import com.google.gson.*;
import map.Map;
import map.Mob_in_map;
import java.io.IOException;
import java.io.InputStream;
import java.nio.ByteBuffer;
import java.nio.channels.FileChannel;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.security.MessageDigest;
import java.util.*;
import java.util.concurrent.ThreadLocalRandom;
import java.util.function.IntSupplier;
import client.Player;
import io.Message;

/** Probability gates the existing natural spawn slots; it never creates or moves a boss. */
public final class BossSpawnConfig {
    private static final Gson JSON = new GsonBuilder().disableHtmlEscaping().serializeNulls().create();
    private static final Path FILE = Path.of("data", "boss_spawn.json");
    private static final Path BACKUPS = Path.of("data", "web_admin", "backups");
    private static final Rule DEFAULT = new Rule(10_000, 60, true, null, null);
    private static final IntSupplier RANDOM = () -> ThreadLocalRandom.current().nextInt(10_000);
    // Every operation shares BossManager's monitor with the actual spawn loop.
    private static java.util.Map<Key, Rule> rules = Collections.emptyMap();
    private static final java.util.Map<Mob_in_map, Long> retryAt = new WeakHashMap<>();
    private static final java.util.Map<Mob_in_map, Integer> originalHp = new WeakHashMap<>();
    private static String diskFingerprint;
    private static boolean initialized;
    private record Key(int mapId, int bossId) { }
    private record Rule(int chanceBp, int retrySeconds, boolean enabled, Integer hp, Integer damage) { }
    private static final class Group {
        final Key key;
        final String mapName, bossName;
        final List<Mob_in_map> slots = new ArrayList<>();
        Group(Key key, String mapName, String bossName) { this.key=key; this.mapName=mapName; this.bossName=bossName; }
    }
    private BossSpawnConfig() { }

    public static void initialize() throws IOException {
        synchronized (BossManager.class) {
            byte[] raw = readFile();
            java.util.Map<Key, Rule> loaded = new HashMap<>();
            try {
                if (raw != null) {
                    JsonElement parsed = JsonParser.parseString(new String(raw, StandardCharsets.UTF_8));
                    require(parsed.isJsonObject(), "Cấu hình boss cần là một object JSON.");
                    JsonObject root = parsed.getAsJsonObject();
                    require(root.keySet().equals(Set.of("version", "rules")), "Trường cấu hình boss không hợp lệ.");
                    int version=number(root,"version",1,2);
                    JsonElement rows = root.get("rules");
                    require(rows != null && rows.isJsonArray() && rows.getAsJsonArray().size()<=256, "Danh sách cấu hình boss không hợp lệ.");
                    java.util.Map<Key, Group> available = groups();
                    for (JsonElement row : rows.getAsJsonArray()) {
                        require(row.isJsonObject(), "Dòng cấu hình boss không hợp lệ.");
                        JsonObject o = row.getAsJsonObject();
                        require(o.keySet().equals(version==1?Set.of("map_id","boss_id","chance_bp","retry_seconds"):Set.of("map_id","boss_id","chance_bp","retry_seconds","enabled","hp","damage")), "Trường cấu hình boss không hợp lệ.");
                        Key key = new Key(number(o,"map_id",0,32767), number(o,"boss_id",0,32767));
                        require(available.containsKey(key), "Cấu hình có cặp boss/map không tồn tại trong server.");
                        Rule rule = new Rule(number(o,"chance_bp",0,10000), number(o,"retry_seconds",10,86400),version==1 || bool(o,"enabled"),version==1?null:optionalNumber(o,"hp",1,2_000_000_000),version==1?null:optionalNumber(o,"damage",0,100_000_000));
                        require(loaded.put(key,rule)==null, "Cấu hình boss/map bị trùng.");
                    }
                }
            } catch (RuntimeException e) {
                throw new IOException("Không đọc được data/boss_spawn.json: " + e.getMessage(), e);
            }
            rules = Collections.unmodifiableMap(loaded);
            diskFingerprint = fingerprint(raw);
            retryAt.clear();
            initialized = true;
            for (Mob_in_map mob:BossManager.entrys) {
                originalHp.putIfAbsent(mob,mob.get_HpMax());
                if (!ruleFor(mob).enabled) disable(mob);
                else mob.setBossAdminDisabled(false);
            }
        }
    }

    public static JsonObject snapshot() {
        synchronized (BossManager.class) {
            ready();
            JsonObject out = new JsonObject();
            out.addProperty("revision",revision());
            out.addProperty("default_chance_bp",DEFAULT.chanceBp);
            out.addProperty("default_retry_seconds",DEFAULT.retrySeconds);
            JsonArray rows = new JsonArray();
            for (Group group : groups().values()) {
                Rule rule = rules.getOrDefault(group.key,DEFAULT);
                JsonObject row = new JsonObject();
                row.addProperty("map_id",group.key.mapId); row.addProperty("boss_id",group.key.bossId);
                row.addProperty("map_name",group.mapName); row.addProperty("boss_name",group.bossName);
                row.addProperty("chance_bp",rule.chanceBp); row.addProperty("retry_seconds",rule.retrySeconds);
                row.addProperty("enabled",rule.enabled); nullable(row,"hp",rule.hp); nullable(row,"damage",rule.damage);
                row.addProperty("custom",rules.containsKey(group.key));
                JsonArray zones = new JsonArray(); int active=0;
                for (Mob_in_map mob : group.slots) {
                    boolean alive = mob.is_boss_active && !mob.isDie;
                    JsonObject zone = new JsonObject(); zone.addProperty("zone",mob.zone_id+1); zone.addProperty("active",alive);
                    int nativeHp=originalHp.getOrDefault(mob,mob.get_HpMax());
                    zone.addProperty("original_hp",nativeHp);zone.addProperty("next_hp",rule.hp==null?nativeHp:rule.hp);
                    zone.addProperty("hp",Math.max(0,mob.hp));zone.addProperty("max_hp",mob.get_HpMax());nullable(zone,"damage",mob.getBossDamageOverride());
                    if (!alive && rule.enabled && rule.chanceBp>0) zone.addProperty("next_attempt_ms",Math.max(mob.time_back,retryAt.getOrDefault(mob,0L)));
                    zones.add(zone); if (alive) active++;
                }
                row.add("zones",zones); row.addProperty("active",active); row.addProperty("total",group.slots.size());
                row.addProperty("respawn_seconds",group.slots.get(0).timeBossRecive/1000);
                rows.add(row);
            }
            out.add("rows",rows); return out;
        }
    }

    public static void validatePair(int mapId,int bossId) {
        synchronized (BossManager.class) {
            ready(); require(groups().containsKey(new Key(mapId,bossId)), "Boss không có điểm xuất hiện tại map đã chọn.");
        }
    }

    public static void save(int mapId,int bossId,int chanceBp,int retrySeconds,String expectedRevision) throws IOException {
        synchronized (BossManager.class) {
            ready();Rule old=rules.getOrDefault(new Key(mapId,bossId),DEFAULT);
            save(mapId,bossId,chanceBp,retrySeconds,old.enabled,old.hp,old.damage,expectedRevision);
        }
    }
    public static void save(int mapId,int bossId,int chanceBp,int retrySeconds,boolean enabled,Integer hp,Integer damage,String expectedRevision) throws IOException {
        require(chanceBp>=0 && chanceBp<=10000, "Tỷ lệ boss phải từ 0 đến 100%.");
        require(retrySeconds>=10 && retrySeconds<=86400, "Thời gian thử lại phải từ 10 đến 86.400 giây.");
        require(hp==null || (hp>=1 && hp<=2_000_000_000),"HP boss phải từ 1 đến 2.000.000.000 hoặc để trống dùng gốc.");
        require(damage==null || (damage>=0 && damage<=100_000_000),"Dame boss phải từ 0 đến 100.000.000 hoặc để trống dùng gốc.");
        change(new Key(mapId,bossId),new Rule(chanceBp,retrySeconds,enabled,hp,damage),expectedRevision);
    }
    public static void reset(int mapId,int bossId,String expectedRevision) throws IOException { change(new Key(mapId,bossId),null,expectedRevision); }

    private static void change(Key key,Rule value,String expectedRevision) throws IOException {
        synchronized (BossManager.class) {
            ready(); validatePair(key.mapId,key.bossId);
            require(revision().equals(expectedRevision), "Cấu hình boss đã thay đổi. Tải lại trang trước khi lưu.");
            byte[] old = readFile();
            require(Objects.equals(diskFingerprint,fingerprint(old)), "File cấu hình boss đã được sửa bên ngoài. Khởi động lại game để nạp đúng file trước khi lưu.");
            java.util.Map<Key, Rule> next = new HashMap<>(rules);
            if (value==null) next.remove(key); else next.put(key,value);
            if (next.equals(rules)) return;
            byte[] data = JSON.toJson(encode(next)).getBytes(StandardCharsets.UTF_8);
            if (old!=null) {
                Files.createDirectories(BACKUPS);
                Files.write(BACKUPS.resolve("boss_spawn_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);
            }
            Files.createDirectories(FILE.getParent());
            Path temp = Files.createTempFile(FILE.getParent(),".boss-spawn-",".tmp");
            try {
                try (FileChannel channel=FileChannel.open(temp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)) {
                    ByteBuffer bytes=ByteBuffer.wrap(data); while(bytes.hasRemaining()) channel.write(bytes); channel.force(true);
                }
                try { Files.move(temp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING); }
                catch (AtomicMoveNotSupportedException e) { Files.move(temp,FILE,StandardCopyOption.REPLACE_EXISTING); }
            } finally { Files.deleteIfExists(temp); }
            rules=Collections.unmodifiableMap(next); diskFingerprint=fingerprint(data);
            // Discard probability delays, but never bypass the game's native death cooldown.
            retryAt.keySet().removeIf(mob -> mob.map_id==key.mapId && mob.template.mob_id==key.bossId);
            Rule current=next.getOrDefault(key,DEFAULT);
            for (Mob_in_map mob:BossManager.entrys) if(mob.map_id==key.mapId && mob.template.mob_id==key.bossId) {
                if (!current.enabled) disable(mob); else mob.setBossAdminDisabled(false);
            }
        }
    }

    public static boolean allowSpawn(Mob_in_map mob,long now) { return allowSpawn(mob,now,RANDOM); }
    static boolean allowSpawn(Mob_in_map mob,long now,IntSupplier random) {
        synchronized (BossManager.class) {
            ready();
            if ((mob.is_boss_active && !mob.isDie) || now<=mob.time_back || now<retryAt.getOrDefault(mob,0L)) return false;
            Rule rule=ruleFor(mob);
            if (!rule.enabled) return false;
            if (rule.chanceBp==10000 || (rule.chanceBp>0 && random.getAsInt()<rule.chanceBp)) {
                retryAt.remove(mob); return true;
            }
            retryAt.put(mob,now+rule.retrySeconds*1000L); return false;
        }
    }
    public static String describe(Mob_in_map mob,long now) {
        synchronized (BossManager.class) {
            ready();
            Rule rule=ruleFor(mob);
            if (!rule.enabled) return " Đã tắt bởi quản trị viên";
            if (mob.is_boss_active && !mob.isDie) return " Còn sống";
            if (rule.chanceBp==0) return " Tạm dừng xuất hiện (0%)";
            long next=Math.max(mob.time_back,retryAt.getOrDefault(mob,0L));
            return next>now?" Thử xuất hiện vào lúc: "+Helps._Time.ConvertTime(next):" Chờ lượt thử xuất hiện";
        }
    }

    /** New HP/damage apply at the next spawn, keeping an active fight unchanged. */
    public static boolean prepareSpawn(Mob_in_map mob) {
        synchronized (BossManager.class) {
            ready();Rule rule=ruleFor(mob);if(!rule.enabled)return false;
            int base=originalHp.computeIfAbsent(mob,m->m.get_HpMax());
            mob.Set_hpMax(rule.hp==null?base:rule.hp);mob.setBossDamageOverride(rule.damage);
            mob.setBossAdminDisabled(false);mob.isATK=true;
            if(mob.MainEff!=null)mob.MainEff.clear();mob.list_fight.clear();mob.top_dame.clear();
            return true;
        }
    }
    private static Rule ruleFor(Mob_in_map mob) { return rules.getOrDefault(new Key(mob.map_id,mob.template.mob_id),DEFAULT); }
    private static void disable(Mob_in_map mob) {
        boolean wasAlive=mob.is_boss_active && !mob.isDie;
        mob.setBossAdminDisabled(true);mob.isATK=false;mob.isDie=true;mob.is_boss_active=false;mob.hp=0;
        mob.list_fight.clear();mob.top_dame.clear();if(mob.MainEff!=null)mob.MainEff.clear();
        Map[] maps=Map.get_map_by_id(mob.map_id);
        if(maps==null || mob.zone_id<0 || mob.zone_id>=maps.length || maps[mob.zone_id]==null)return;
        Map map=maps[mob.zone_id];map.Boss_entrys.remove(mob);
        for(Player p:new ArrayList<>(map.players)) {
            if(p==null)continue;
            if(p.other_mob_inside!=null)p.other_mob_inside.remove(mob.index);
            if(p.other_mob_inside_update!=null)p.other_mob_inside_update.remove(mob.index);
            if(wasAlive && p.conn!=null) {
                try { Message packet=new Message(17);packet.writer().writeShort(-1);packet.writer().writeShort(mob.index);p.conn.addmsg(packet);packet.cleanup(); }
                catch(IOException | RuntimeException e) { System.err.println("Không gửi được thông báo ẩn boss cho một phiên."); }
            }
        }
        // Do not call SetDie/BossDie: disabling grants no loot, XP or kill credit,
        // and it leaves the existing death cooldown unchanged.
    }

    private static java.util.Map<Key,Group> groups() {
        java.util.Map<Key,Group> groups=new TreeMap<>(Comparator.comparingInt(Key::mapId).thenComparingInt(Key::bossId));
        for (Mob_in_map mob : BossManager.entrys) {
            if (mob==null || mob.template==null) continue;
            Map[] zones=Map.get_map_by_id(mob.map_id);
            if (zones==null || mob.zone_id<0 || mob.zone_id>=zones.length || zones[mob.zone_id]==null) continue;
            Key key=new Key(mob.map_id,mob.template.mob_id);
            Group group=groups.computeIfAbsent(key,k -> new Group(k,zones[mob.zone_id].name,mob.template.name));
            group.slots.add(mob);
        }
        for (Group group : groups.values()) group.slots.sort(Comparator.comparingInt(mob -> mob.zone_id));
        return groups;
    }
    private static JsonObject encode(java.util.Map<Key,Rule> values) {
        JsonObject root=new JsonObject(); root.addProperty("version",2); JsonArray rows=new JsonArray();
        values.entrySet().stream().sorted(java.util.Map.Entry.comparingByKey(Comparator.comparingInt(Key::mapId).thenComparingInt(Key::bossId))).forEach(entry -> {
            JsonObject row=new JsonObject(); row.addProperty("map_id",entry.getKey().mapId); row.addProperty("boss_id",entry.getKey().bossId);
            Rule rule=entry.getValue();row.addProperty("chance_bp",rule.chanceBp); row.addProperty("retry_seconds",rule.retrySeconds);
            row.addProperty("enabled",rule.enabled);nullable(row,"hp",rule.hp);nullable(row,"damage",rule.damage);rows.add(row);
        });
        root.add("rules",rows); return root;
    }
    private static String revision() { return fingerprint(JSON.toJson(encode(rules)).getBytes(StandardCharsets.UTF_8)); }
    private static byte[] readFile() throws IOException {
        if (!Files.exists(FILE,LinkOption.NOFOLLOW_LINKS)) return null;
        if (!Files.isRegularFile(FILE,LinkOption.NOFOLLOW_LINKS)) throw new IOException("data/boss_spawn.json phải là file thường.");
        try (InputStream input=Files.newInputStream(FILE)) {
            byte[] raw=input.readNBytes(65537); if(raw.length>65536) throw new IOException("Cấu hình boss vượt 64 KB."); return raw;
        }
    }
    private static String fingerprint(byte[] raw) {
        if(raw==null) return "missing";
        try { return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(raw)); }
        catch (Exception e) { throw new IllegalStateException(e); }
    }
    private static int number(JsonObject o,String name,int min,int max) {
        JsonElement raw=o.get(name);
        require(raw!=null && raw.isJsonPrimitive() && raw.getAsJsonPrimitive().isNumber() && raw.getAsString().matches("-?[0-9]{1,11}"),"Trường "+name+" phải là số nguyên.");
        long value=Long.parseLong(raw.getAsString()); require(value>=min && value<=max,"Trường "+name+" ngoài giới hạn."); return (int)value;
    }
    public static Integer optionalNumber(JsonObject o,String name,int min,int max) {
        require(o.has(name),"Thiếu trường "+name+".");return o.get(name).isJsonNull()?null:number(o,name,min,max);
    }
    public static boolean bool(JsonObject o,String name) {
        JsonElement raw=o.get(name);require(raw!=null && raw.isJsonPrimitive() && raw.getAsJsonPrimitive().isBoolean(),"Trường "+name+" phải là boolean.");return raw.getAsBoolean();
    }
    private static void nullable(JsonObject o,String name,Integer value) { if(value==null)o.add(name,JsonNull.INSTANCE);else o.addProperty(name,value); }
    private static void ready() { require(initialized,"Chưa khởi tạo cấu hình boss."); }
    private static void require(boolean ok,String message) { if(!ok) throw new IllegalArgumentException(message); }
}
