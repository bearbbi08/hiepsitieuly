package core;

import com.google.gson.*;
import map.Map;
import map.Mob_in_map;
import map.LeaveItemMap;
import client.Player;
import template.ItemTemplate7;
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

/** A kill rolls once against an immutable rule; legacy loot remains the default. */
public final class MedalDropConfig {
    private static final Gson JSON=new GsonBuilder().disableHtmlEscaping().create();
    private static final Path FILE=Path.of("data","medal_drops.json");
    private static final Path BACKUPS=Path.of("data","web_admin","backups");
    private static final List<String> SOURCES=List.of("mob","boss","battlefield","siege");
    private static final java.util.Map<String,Rule> DEFAULTS=createDefaults();
    private static volatile java.util.Map<String,Rule> overrides=Collections.emptyMap();
    private static volatile boolean initialized;
    private static String diskFingerprint;
    public record Rule(String mode,int chanceBp,int quantity,List<Short> materials) {
        public Rule { materials=List.copyOf(materials); }
        public boolean legacy() { return mode.equals("legacy"); }
    }
    private MedalDropConfig() { }
    public static boolean isMaterial(int id) { return id>=46 && id<=345; }
    public static Rule rule(String source) {
        ready(); validSource(source);
        Rule rule=overrides.get(source); return rule==null?defaults(source):rule;
    }
    public static String sourceFor(Map map,Mob_in_map mob) {
        if(mob.isBoss()) return "boss";
        if(mob.isBattlefieldFactionGuard()) return "battlefield";
        if(map.isMapChiemThanh() && (mob.template.mob_id==151 || mob.template.mob_id==152)) return "siege";
        return "mob";
    }
    public static void drop(Rule rule,Map map,Mob_in_map mob,Player player) throws IOException {
        if(map==null || mob==null || player==null || !player.isDropMaterialMedal) return;
        short id=choose(rule,()->ThreadLocalRandom.current().nextInt(10000),bound->ThreadLocalRandom.current().nextInt(bound));
        if(id>=0) LeaveItemMap.leave_item_by_type7(map,id,player,mob.index,player.index,rule.quantity);
    }
    static short choose(Rule rule,IntSupplier roll,IntUnaryOperator pick) {
        if(!rule.mode.equals("custom") || rule.chanceBp==0) return -1;
        if(rule.chanceBp<10000 && roll.getAsInt()>=rule.chanceBp) return -1;
        return rule.materials.get(pick.applyAsInt(rule.materials.size()));
    }

    public static synchronized void initialize() throws IOException {
        byte[] raw=readFile(); java.util.Map<String,Rule> loaded=new HashMap<>();
        try {
            if(raw!=null) {
                JsonElement parsed=JsonParser.parseString(new String(raw,StandardCharsets.UTF_8));
                require(parsed.isJsonObject(),"Cấu hình nguyên liệu phải là object JSON.");
                JsonObject root=parsed.getAsJsonObject();
                require(root.keySet().equals(Set.of("version","rules")) && number(root,"version",1,1)==1,"Phiên bản cấu hình nguyên liệu không hợp lệ.");
                JsonElement rows=root.get("rules");require(rows!=null && rows.isJsonArray() && rows.getAsJsonArray().size()<=4,"Danh sách nguồn rơi không hợp lệ.");
                for(JsonElement row:rows.getAsJsonArray()) {
                    require(row.isJsonObject(),"Dòng cấu hình nguyên liệu không hợp lệ.");JsonObject o=row.getAsJsonObject();
                    require(o.keySet().equals(Set.of("source","mode","chance_bp","quantity","material_ids")),"Trường cấu hình nguyên liệu không hợp lệ.");
                    String source=text(o,"source"), mode=text(o,"mode");validSource(source);
                    require(mode.equals("custom") || mode.equals("off"),"Chế độ lưu nguyên liệu không hợp lệ.");
                    Rule rule=custom(mode,number(o,"chance_bp",0,10000),number(o,"quantity",1,100),materialIds(o.get("material_ids")));
                    require(loaded.put(source,rule)==null,"Nguồn rơi bị trùng trong cấu hình.");
                }
            }
        } catch(RuntimeException e) { throw new IOException("Không đọc được data/medal_drops.json: "+e.getMessage(),e); }
        overrides=Collections.unmodifiableMap(loaded);diskFingerprint=fingerprint(raw);initialized=true;
    }
    public static synchronized JsonObject snapshot() {
        ready();JsonObject out=new JsonObject();out.addProperty("revision",revision());JsonArray sources=new JsonArray();
        for(String source:SOURCES) {
            Rule r=rule(source);JsonObject o=encodeRule(source,r);o.addProperty("label",label(source));o.addProperty("description",description(source));
            o.addProperty("custom",overrides.containsKey(source));sources.add(o);
        }
        out.add("sources",sources);JsonArray catalog=new JsonArray();
        for(int id=46;id<=345;id++) if(validMaterial(id)) {
            JsonObject o=new JsonObject();o.addProperty("id",id);o.addProperty("name",ItemTemplate7.item.get(id).getName());catalog.add(o);
        }
        out.add("materials",catalog);return out;
    }
    public static void validateSource(String source) { validSource(source); }
    public static List<Short> materialIds(JsonElement raw) {
        require(raw!=null && raw.isJsonArray() && raw.getAsJsonArray().size()>=1 && raw.getAsJsonArray().size()<=300,"Chọn từ 1 đến 300 nguyên liệu.");
        Set<Short> seen=new TreeSet<>();
        for(JsonElement value:raw.getAsJsonArray()) {
            JsonObject temp=new JsonObject();temp.add("id",value);short id=(short)number(temp,"id",46,345);
            require(validMaterial(id) && seen.add(id),"Nguyên liệu không tồn tại hoặc bị chọn trùng.");
        }
        return List.copyOf(seen);
    }
    public static Rule custom(String mode,int chanceBp,int quantity,List<Short> ids) {
        require(mode.equals("custom") || mode.equals("off"),"Chế độ nguyên liệu không hợp lệ.");
        require(chanceBp>=0 && chanceBp<=10000,"Tỷ lệ phải từ 0 đến 100%.");require(quantity>=1 && quantity<=100,"Số lượng phải từ 1 đến 100.");
        require(ids!=null && !ids.isEmpty() && ids.size()<=300,"Chọn từ 1 đến 300 nguyên liệu.");
        Set<Short> sorted=new TreeSet<>();for(Short id:ids)require(id!=null && validMaterial(id) && sorted.add(id),"Nguyên liệu không tồn tại hoặc bị trùng.");
        return new Rule(mode,chanceBp,quantity,List.copyOf(sorted));
    }
    public static synchronized void save(String source,String mode,Integer chanceBp,Integer quantity,List<Short> ids,String expected) throws IOException {
        ready();validSource(source);require(List.of("legacy","off","custom").contains(mode),"Chế độ rơi không hợp lệ.");
        require(revision().equals(expected),"Cấu hình nguyên liệu đã thay đổi. Tải lại trang trước khi lưu.");
        Rule next=null;
        if(mode.equals("custom")) {
            require(chanceBp!=null && quantity!=null,"Thiếu tỷ lệ hoặc số lượng nguyên liệu.");next=custom(mode,chanceBp,quantity,ids);
        } else if(mode.equals("off")) {
            Rule old=rule(source);next=new Rule("off",old.chanceBp,old.quantity,old.materials);
        }
        java.util.Map<String,Rule> values=new HashMap<>(overrides);
        if(next==null)values.remove(source);else values.put(source,next);
        byte[] old=readFile();
        require(Objects.equals(diskFingerprint,fingerprint(old)),"File nguyên liệu đã được sửa bên ngoài. Khởi động lại game để nạp đúng cấu hình.");
        if(values.equals(overrides))return;
        byte[] data=JSON.toJson(encode(values)).getBytes(StandardCharsets.UTF_8);
        if(old!=null){Files.createDirectories(BACKUPS);Files.write(BACKUPS.resolve("medal_drops_"+System.currentTimeMillis()+"_"+UUID.randomUUID()+".json"),old,StandardOpenOption.CREATE_NEW);}
        Files.createDirectories(FILE.getParent());Path temp=Files.createTempFile(FILE.getParent(),".medal-drops-",".tmp");
        try {
            try(FileChannel channel=FileChannel.open(temp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)){
                ByteBuffer bytes=ByteBuffer.wrap(data);while(bytes.hasRemaining())channel.write(bytes);channel.force(true);
            }
            try{Files.move(temp,FILE,StandardCopyOption.ATOMIC_MOVE,StandardCopyOption.REPLACE_EXISTING);}
            catch(AtomicMoveNotSupportedException e){Files.move(temp,FILE,StandardCopyOption.REPLACE_EXISTING);}
        }finally{Files.deleteIfExists(temp);}
        overrides=Collections.unmodifiableMap(values);diskFingerprint=fingerprint(data);
    }
    private static Rule defaults(String source) { return DEFAULTS.get(source); }
    private static java.util.Map<String,Rule> createDefaults() {
        java.util.Map<String,Rule> result=new HashMap<>();for(String source:SOURCES)result.put(source,makeDefault(source));return Collections.unmodifiableMap(result);
    }
    private static Rule makeDefault(String source) {
        List<Short> ids=new ArrayList<>();
        if(source.equals("battlefield")){for(short id:new short[]{128,129,133,134,136,141})ids.add(id);}
        else {int start=source.equals("mob")?46:136,end=source.equals("mob")?115:145;for(int id=start;id<=end;id++)ids.add((short)id);}
        return new Rule("legacy",0,1,ids);
    }
    private static boolean validMaterial(int id) { return isMaterial(id) && id<ItemTemplate7.item.size() && ItemTemplate7.item.get(id)!=null && ItemTemplate7.item.get(id).getId()==id && ItemTemplate7.item.get(id).getName()!=null; }
    private static JsonObject encodeRule(String source,Rule rule) {
        JsonObject o=new JsonObject();o.addProperty("source",source);o.addProperty("mode",rule.mode);o.addProperty("chance_bp",rule.chanceBp);o.addProperty("quantity",rule.quantity);
        JsonArray ids=new JsonArray();for(short id:rule.materials)ids.add(id);o.add("material_ids",ids);return o;
    }
    private static JsonObject encode(java.util.Map<String,Rule> values) {
        JsonObject out=new JsonObject();out.addProperty("version",1);JsonArray rows=new JsonArray();
        for(String source:SOURCES)if(values.containsKey(source))rows.add(encodeRule(source,values.get(source)));out.add("rules",rows);return out;
    }
    private static String revision(){return fingerprint(JSON.toJson(encode(overrides)).getBytes(StandardCharsets.UTF_8));}
    private static byte[] readFile() throws IOException {
        if(!Files.exists(FILE,LinkOption.NOFOLLOW_LINKS))return null;
        if(!Files.isRegularFile(FILE,LinkOption.NOFOLLOW_LINKS))throw new IOException("data/medal_drops.json phải là file thường.");
        try(InputStream input=Files.newInputStream(FILE)){byte[] raw=input.readNBytes(65537);if(raw.length>65536)throw new IOException("Cấu hình nguyên liệu vượt 64 KB.");return raw;}
    }
    private static String fingerprint(byte[] bytes){if(bytes==null)return "missing";try{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(bytes));}catch(Exception e){throw new IllegalStateException(e);}}
    private static int number(JsonObject o,String name,int min,int max){JsonElement raw=o.get(name);require(raw!=null && raw.isJsonPrimitive() && raw.getAsJsonPrimitive().isNumber() && raw.getAsString().matches("-?[0-9]{1,11}"),"Trường "+name+" phải là số nguyên.");long value=Long.parseLong(raw.getAsString());require(value>=min && value<=max,"Trường "+name+" ngoài giới hạn.");return(int)value;}
    private static String text(JsonObject o,String name){JsonElement e=o.get(name);require(e!=null && e.isJsonPrimitive() && e.getAsJsonPrimitive().isString(),"Thiếu trường "+name+".");return e.getAsString();}
    private static void validSource(String source){require(SOURCES.contains(source),"Nguồn rơi nguyên liệu không hợp lệ.");}
    private static void ready(){require(initialized,"Chưa khởi tạo cấu hình rơi nguyên liệu.");}
    private static void require(boolean ok,String message){if(!ok)throw new IllegalArgumentException(message);}
    private static String label(String source){return switch(source){case "mob"->"Quái thường";case "boss"->"Boss";case "battlefield"->"Lính chiến trường";case "siege"->"Boss chiếm thành";default->throw new IllegalArgumentException();};}
    private static String description(String source){return switch(source){
        case "mob"->"Mỗi quái đủ điều kiện rơi nguyên liệu gốc: chênh cấp tối đa 10, ngoài Làng Phủ Sương; không gồm quái chuyên rơi ngọc khảm, lính chiến trường và boss chiếm thành.";
        case "boss"->"Mỗi boss thuộc luồng rơi đồ boss. Giữ hạn chế map 0/3 của các boss làng trong source.";
        case "battlefield"->"Mỗi lính phe đối địch tại map 61. Giữ điểm chiến trường; chế độ gốc có lượt rơi riêng 10% theo game.";
        case "siege"->"Mỗi boss ID 151/152 ở các map chiếm thành. Chỉ đổi nguyên liệu mề đay; giữ các phần thưởng và luật chiếm thành khác.";
        default->throw new IllegalArgumentException();};}
}
