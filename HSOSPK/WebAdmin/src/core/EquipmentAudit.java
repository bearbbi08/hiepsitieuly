package core;

import com.google.gson.*;
import template.*;
import java.util.*;

/** Compare stored base params, never the already-enhanced display value. */
public final class EquipmentAudit {
    private EquipmentAudit() { }
    private static final Set<Integer> STAR_AFFIX=Set.of(-111,-110,-109,-108,-107,-102,-113,-105,-101,-86,-84,-82,-80,-89,-87,-104,-103,-91,-123,-122,-121,-120,-119,-114,-125,-117,-128,99,-85,-83,-81,-88,-116,-115,-92,-90);
    public static JsonObject inspect(Item3 item) {
        JsonObject out=new JsonObject();JsonArray reasons=new JsonArray(),attributes=new JsonArray();
        String status="ok";ItemTemplate3 t=template(item.id);
        if(t==null){status="invalid";reasons.add("ID trang bị không có mẫu trong server.");}
        boolean star=item.id>=4656&&item.id<=4675,medal=Helps.CheckItem.isMeDay(item.id);
        boolean normal=t!=null&&!medal&&!Helps.CheckItem.isTT(item.id)&&!Helps.CheckItem.isArmor(item.id)&&t.getType()>=0&&t.getType()<=11&&t.getType()!=7;
        boolean supported=star||medal||normal;
        if(!supported&&t!=null){status=severity(status,"review");reasons.add("Loại đặc biệt/cánh/giáp: cần đối chiếu thủ công, chưa kết luận vượt gốc.");}
        if(supported&&(item.tier<0||item.tier>15||item.color<0||item.color>(star?5:medal?4:5)||item.tierStar<0||item.tierStar>(star?9:0))){status="invalid";reasons.add("Cấp, bậc hoặc phẩm chất ngoài giới hạn của loại trang bị.");}
        if(star&&item.tierStar>=0&&item.tierStar<=9&&item.level!=45+10*item.tierStar){status=severity(status,"review");reasons.add("Cấp yêu cầu không khớp cấp Tinh Tú.");}
        if(t!=null&&(item.type!=t.getType()||item.clazz!=t.getClazz())){status=severity(status,"review");reasons.add("Loại/lớp trang bị khác mẫu gốc; cần kiểm tra.");}
        Map<Integer,Long> limits=new HashMap<>();
        if(normal) {
            // Original loot rolls any small base (<10) into 0..9; rebuild may
            // set the two binary options to 2. These are valid native values.
            for(Option o:t.getOp()){long base=o.getParam(0);put(limits,o.id,o.id==37||o.id==38?Math.max(base,2):base<10?9:base);}
            expandFamilies(limits);
        }
        if(star&&item.tierStar>=0&&item.tierStar<=9&&item.color>=0&&item.color<=5) {
            for(ItemTemplate3 candidate:ItemTemplate3.item) {
                if(candidate==null||candidate.getColor()!=4||candidate.getType()!=item.type||Math.abs(candidate.getLevel()-(45+10*item.tierStar))>9)continue;
                int clazz=t==null?item.clazz:t.getClazz();
                if(clazz!=4&&candidate.getClazz()!=clazz&&candidate.getClazz()!=4)continue;
                for(Option o:candidate.getOp())if(o.id!=71)put(limits,o.id,o.id==37||o.id==38?2:(long)(o.getParam(0)*item.color*.25));
            }
            expandFamilies(limits);
            for(int id:STAR_AFFIX)put(limits,id,Set.of(-115,-103,-88,-87).contains(id)?180000:200+(long)Math.ceil(item.tierStar*item.color*5.767));
            put(limits,-127,10000);put(limits,-126,900);put(limits,37,2);put(limits,38,2);
        }
        if(medal&&item.color>=0&&item.color<=4) {
            int c=item.color;int[] base={400,400,500,600,800},vip={800,900,1100,1350,1500},damage={160,207,254,300,347},hidden={4,5,7,8,11};
            for(int id=0;id<=6;id++)put(limits,id,base[c]);
            for(int id=7;id<=13;id++)put(limits,id,damage[c]);
            for(int id=14;id<=36;id++)put(limits,id,id>=23&&id<=26?31:200);
            put(limits,37,1);put(limits,38,1);put(limits,96,hidden[c]);
            for(int id=76;id<=89;id++)put(limits,id,vip[c]);
            for(int id=95;id<=98;id++)if(id!=96)put(limits,id,vip[c]);
        }
        if(item.op==null){status="invalid";reasons.add("Danh sách thuộc tính bị lỗi.");}
        else {
            Set<Byte> seen=new HashSet<>();
            if(item.op.isEmpty()&&t!=null&&!t.getOp().isEmpty()&&supported){status=severity(status,"review");reasons.add("Trang bị không còn thuộc tính gốc.");}
            for(Option op:item.op) {
                if(op==null){status="invalid";reasons.add("Có dòng thuộc tính không đọc được.");continue;}
                JsonObject row=new JsonObject();int id=op.id,base=op.getParam(0);row.addProperty("id",id);row.addProperty("name",optionName(id));row.addProperty("base",base);
                try{row.addProperty("display",op.getParam(item.tier));}catch(RuntimeException e){row.add("display",JsonNull.INSTANCE);}
                String flag="ok";
                if(!seen.add(op.id)){flag="review";reasons.add("Thuộc tính trùng ID "+id+"; cần đối chiếu.");}
                if(id>=58&&id<=60||id>=100&&id<=107){
                    row.addProperty("basis","Mã khảm ngọc, không so như chỉ số sát thương.");
                    if(base < -1||base>=ItemTemplate7.item.size()){flag="review";reasons.add("Mã khảm ngọc ngoài danh mục, cần kiểm tra.");}
                } else if(supported&&limits.containsKey(id)) {
                    long limit=limits.get(id);row.addProperty("limit",limit);row.addProperty("basis",star?"Trần công thức Tinh Tú theo cấp/phẩm chất":medal?"Trần nguyên bản mề đay theo phẩm chất":"Mẫu gốc và nhóm thuộc tính được đổi hợp lệ");
                    if(base>limit){flag="over";reasons.add(optionName(id)+": giá trị gốc "+base+" > "+limit+".");}
                    else if(base<0&&id>=0&&id<=40){flag="invalid";reasons.add(optionName(id)+": chỉ số gốc âm.");}
                } else if(id==61&&base==0) row.addProperty("basis","Dấu sách kỹ năng đã dùng.");
                else {flag="review";row.addProperty("basis","Chưa có mốc gốc đủ chắc chắn; kiểm tra thủ công.");}
                row.addProperty("status",flag);status=severity(status,flag);attributes.add(row);
            }
        }
        out.addProperty("status",status);out.add("reasons",reasons);out.add("attributes",attributes);return out;
    }
    private static void expandFamilies(Map<Integer,Long> limits){for(int[] family:new int[][]{{0,1,2,3,4,5,6},{7,8,9,10,11,12,13},{16,17,18,19,20,21,22}}){long max=-1;for(int id:family)max=Math.max(max,limits.getOrDefault(id,-1L));if(max>=0)for(int id:family)put(limits,id,max);}}
    private static void put(Map<Integer,Long> m,int id,long value){m.merge((int)(byte)id,value,Math::max);}
    public static ItemTemplate3 template(int id){return id>=0&&id<ItemTemplate3.item.size()?ItemTemplate3.item.get(id):null;}
    private static String optionName(int id){int u=id<0?id+256:id;return u<OptionItem.entrys.size()&&u>=0?OptionItem.entrys.get(u).getName():"Thuộc tính "+id;}
    private static String severity(String a,String b){return weight(b)>weight(a)?b:a;}
    private static int weight(String s){return switch(s){case "invalid"->3;case "over"->2;case "review"->1;default->0;};}
}
