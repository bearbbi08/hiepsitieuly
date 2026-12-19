package core;

import client.Player;
import com.google.gson.*;
import io.Session;
import template.OptionItem;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.security.MessageDigest;
import java.util.*;
import java.util.concurrent.atomic.AtomicLong;
import java.util.function.Supplier;

/** Runtime caps affect computed character values; equipment and spent points stay intact. */
public final class CharacterStatLimits {
    private static final Path FILE=Path.of("data","character_stat_limits.json");
    private static final Path BACKUPS=Path.of("data","web_admin","backups");
    private static final Gson JSON=new GsonBuilder().disableHtmlEscaping().create();
    private static final int NUMBER_MAX=2_000_000_000;
    private static volatile Map<String,Integer> limits=Map.of();
    private static volatile boolean initialized;
    private static String diskFingerprint;
    private static final ThreadLocal<Boolean> RAW=ThreadLocal.withInitial(()->false);
    private static final AtomicLong corrections=new AtomicLong();
    private CharacterStatLimits(){}
    public static int version(){return 1;}
    public static int percentLimitsVersion(){return 2;}
    public record Definition(String key,String name,String unit,int min,int hardMax,int defaultMax,boolean percent){}
    public static int optionId(int id){return id<0?id&255:id;}
    private static boolean percent(int id){
        // These native combat formulas use basis points even when catalog labels are incomplete.
        return (id>=7&&id<=13)||(id>=15&&id<=20)||(id>=27&&id<=36)
            ||(id<OptionItem.entrys.size()&&OptionItem.entrys.get(id).getIspercent()==1);
    }
    private static Definition optionDefinition(int id){
        require(id>=0&&id<OptionItem.entrys.size(),"Thuộc tính không tồn tại.");
        OptionItem item=OptionItem.entrys.get(id);int kind=item.getIspercent();
        require(kind>=0&&kind<=2,"Mục này không phải thuộc tính số của nhân vật.");
        boolean isPercent=percent(id);int max=NUMBER_MAX;
        return new Definition("o:"+id,item.getName(),isPercent?"%":kind==2?"đơn vị thời gian gốc":"điểm",0,max,max,isPercent);
    }
    public static List<Definition> definitions(){
        List<Definition> rows=new ArrayList<>();
        rows.add(new Definition("hp_max","HP tối đa","HP",1,NUMBER_MAX,NUMBER_MAX,false));
        rows.add(new Definition("mp_max","MP tối đa","MP",1,NUMBER_MAX,NUMBER_MAX,false));
        String[] names={"Sức mạnh tổng","Khéo léo tổng","Thể lực tổng","Tinh thần tổng"};
        for(int i=0;i<4;i++)rows.add(new Definition("point_"+(i+1),names[i],"điểm",0,NUMBER_MAX,NUMBER_MAX,false));
        for(int id=0;id<OptionItem.entrys.size();id++){
            int kind=OptionItem.entrys.get(id).getIspercent();
            if(kind>=0&&kind<=2)rows.add(optionDefinition(id));
        }
        return List.copyOf(rows);
    }
    private static Definition definition(String key){
        for(Definition d:definitions())if(d.key.equals(key))return d;
        throw new IllegalArgumentException("Thuộc tính không tồn tại hoặc không được chỉnh.");
    }
    public static int cap(String key,long value){
        ready();int floor=(key.equals("hp_max")||key.equals("mp_max"))?1:0;
        int maximum=limits.getOrDefault(key,NUMBER_MAX);
        return (int)Math.max(floor,Math.min(value,RAW.get()?NUMBER_MAX:maximum));
    }
    public static int option(int id,long value){return cap("o:"+optionId(id),value);}
    public static int combined(Player player,int id){return option(id,(long)player.total_item_param(id)+player.total_skill_param(id));}
    private static <T>T raw(Supplier<T> action){boolean previous=RAW.get();RAW.set(true);try{return action.get();}finally{RAW.set(previous);}}
    public static int boundedChange(int current,long delta,int maximum){
        int safe=Math.max(0,Math.min(current,maximum));
        if(delta>=0)return safe+(int)Math.min(delta,(long)maximum-safe);
        return delta<=-(long)safe?0:safe+(int)delta;
    }
    public static boolean normalize(Player player){
        synchronized(player){
            int hp=player.isDie?0:Math.max(0,Math.min(player.hp,player.get_HpMax()));
            int mp=Math.max(0,Math.min(player.mp,player.get_MpMax()));
            boolean changed=hp!=player.hp||mp!=player.mp;
            player.hp=hp;player.mp=mp;if(changed)corrections.incrementAndGet();return changed;
        }
    }
    public static int change(Player player,int type,long delta){
        require(type==0||type==1,"Loại hồi phục không hợp lệ.");
        synchronized(player){
            normalize(player);if(player.isDie)return 0;
            int before=type==0?player.hp:player.mp;
            int after=boundedChange(before,delta,type==0?player.get_HpMax():player.get_MpMax());
            if(type==0)player.hp=after;else player.mp=after;
            return after-before;
        }
    }
    public static synchronized void initialize()throws IOException{
        byte[] bytes=read();Map<String,Integer> next=new TreeMap<>();
        try{
            if(bytes!=null){
                JsonObject o=JsonParser.parseString(new String(bytes,StandardCharsets.UTF_8)).getAsJsonObject();
                require(o.keySet().equals(Set.of("version","limits"))&&integer(o.get("version"))==1,"Phiên bản cấu hình không hợp lệ.");
                JsonObject data=o.getAsJsonObject("limits");require(data!=null&&data.size()<=512,"Danh sách giới hạn không hợp lệ.");
                for(String key:data.keySet()){Definition d=definition(key);int value=integer(data.get(key));validate(d,value);next.put(key,value);}
            }
        }catch(RuntimeException e){throw new IOException("Không đọc được data/character_stat_limits.json: "+e.getMessage(),e);}
        limits=Map.copyOf(next);diskFingerprint=fingerprint(bytes);initialized=true;
    }
    private static void ready(){if(!initialized)try{initialize();}catch(IOException e){throw new IllegalStateException("Không nạp được giới hạn thuộc tính.",e);}}
    private static JsonObject encode(Map<String,Integer> values){JsonObject out=new JsonObject(),data=new JsonObject();out.addProperty("version",1);new TreeMap<>(values).forEach(data::addProperty);out.add("limits",data);return out;}
    public static synchronized String revision(){ready();return fingerprint(JSON.toJson(encode(limits)).getBytes(StandardCharsets.UTF_8));}
    private static int integer(JsonElement e){require(e!=null&&e.isJsonPrimitive()&&e.getAsJsonPrimitive().isNumber()&&e.getAsString().matches("[0-9]{1,10}"),"Giới hạn cần là số nguyên hợp lệ.");long v=e.getAsLong();require(v<=NUMBER_MAX,"Giá trị vượt mức hỗ trợ.");return (int)v;}
    private static void validate(Definition d,int value){require(value>=d.min&&value<=d.hardMax,"Giá trị nằm ngoài khoảng game hỗ trợ.");}
    public static synchronized void save(String key,Integer maximum,String expected)throws IOException{
        ready();require(revision().equals(expected),"Giới hạn đã thay đổi. Tải lại trang trước khi lưu.");
        require(Objects.equals(diskFingerprint,fingerprint(read())),"File giới hạn đã thay đổi ngoài trang admin. Khởi động lại game để nạp file mới.");
        Definition d=definition(key);if(maximum!=null)validate(d,maximum);
        Map<String,Integer> next=new TreeMap<>(limits);if(maximum==null)next.remove(key);else next.put(key,maximum);
        byte[] bytes=JSON.toJson(encode(next)).getBytes(StandardCharsets.UTF_8);Files.createDirectories(FILE.getParent());
        if(Files.exists(FILE)){Files.createDirectories(BACKUPS);Files.copy(FILE,BACKUPS.resolve("character_stat_limits-"+System.currentTimeMillis()+"-"+UUID.randomUUID()+".json"));}
        Path temp=Files.createTempFile(FILE.getParent(),"stat-limits-",".tmp");
        try{
            try(var channel=java.nio.channels.FileChannel.open(temp,StandardOpenOption.WRITE,StandardOpenOption.TRUNCATE_EXISTING)){var buffer=java.nio.ByteBuffer.wrap(bytes);while(buffer.hasRemaining())channel.write(buffer);channel.force(true);}
            Files.move(temp,FILE,StandardCopyOption.REPLACE_EXISTING,StandardCopyOption.ATOMIC_MOVE);
        }finally{Files.deleteIfExists(temp);}
        limits=Map.copyOf(next);diskFingerprint=fingerprint(bytes);
    }
    public static synchronized JsonObject snapshot(){
        ready();Map<String,Integer> current=limits;JsonObject out=new JsonObject();out.addProperty("revision",revision());out.addProperty("corrected_vitals",corrections.get());JsonArray rows=new JsonArray();
        for(Definition d:definitions()){
            JsonObject row=new JsonObject();row.addProperty("key",d.key);row.addProperty("name",d.name);row.addProperty("unit",d.unit);row.addProperty("percent",d.percent);row.addProperty("min",d.min);row.addProperty("hard_max",d.hardMax);row.addProperty("default_max",d.defaultMax);row.addProperty("maximum",current.getOrDefault(d.key,d.defaultMax));row.addProperty("custom",current.containsKey(d.key));rows.add(row);
        }
        out.add("rows",rows);return out;
    }
    private static int value(Player p,String key){
        if(key.equals("hp_max"))return p.get_HpMax();if(key.equals("mp_max"))return p.get_MpMax();
        if(key.startsWith("point_"))return p.statPoint(Integer.parseInt(key.substring(6)));
        return p.get_param_view_in4(Integer.parseInt(key.substring(2)));
    }
    public static JsonObject monitor(Player player){
        synchronized(player){
            normalize(player);
            JsonObject out=new JsonObject();out.addProperty("name",player.name);out.addProperty("level",player.level);out.addProperty("hp",player.hp);out.addProperty("hp_max",player.get_HpMax());out.addProperty("mp",player.mp);out.addProperty("mp_max",player.get_MpMax());out.addProperty("dead",player.isDie);out.addProperty("observed_at",java.time.Instant.now().toString());JsonArray rows=new JsonArray();
            for(Definition d:definitions()){int before=raw(()->value(player,d.key)),after=value(player,d.key);JsonObject row=new JsonObject();row.addProperty("key",d.key);row.addProperty("raw",before);row.addProperty("effective",after);row.addProperty("limited",before>after);rows.add(row);}
            out.add("rows",rows);return out;
        }
    }
    public static int refreshOnline(){
        int refreshed=0;List<Session> sessions;synchronized(Session.client_entrys){sessions=new ArrayList<>(Session.client_entrys);}
        for(Session session:sessions){Player p=session.p;if(p==null||!p.already_setup)continue;normalize(p);refreshed++;try{Service.send_char_main_in4(p);}catch(IOException e){System.err.println("Không gửi được thuộc tính sau cập nhật giới hạn.");}}
        return refreshed;
    }
    private static byte[] read()throws IOException{if(!Files.exists(FILE))return null;if(!Files.isRegularFile(FILE)||Files.size(FILE)>65536)throw new IOException("File giới hạn không hợp lệ hoặc quá lớn.");return Files.readAllBytes(FILE);}
    private static String fingerprint(byte[] data){if(data==null)return "missing";try{return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(data));}catch(Exception e){throw new IllegalStateException(e);}}
    private static void require(boolean condition,String message){if(!condition)throw new IllegalArgumentException(message);}
}
