package core;

import client.Player;
import com.google.gson.*;
import java.util.*;
import template.*;

/** Requirements are checked and deducted only from the uncommitted inventory copy. */
public final class NpcQuestRecipe {
    private NpcQuestRecipe() { }
    public static int version(){return 3;}
    public static String objective(JsonObject q){return q.has("objective")?NpcAdminConfig.text(q,"objective",12):"kill";}
    public static boolean isKill(JsonObject q){return objective(q).equals("kill");}
    public static boolean eventFlow(JsonObject q){return q.has("event_flow")&&NpcAdminConfig.bool(q,"event_flow");}
    public static int cookSeconds(JsonObject q){return q.has("craft_seconds")?NpcAdminConfig.num(q,"craft_seconds",0,604800):0;}
    public static int exchangeGroup(JsonObject q){return q.has("exchange_item_group")?NpcAdminConfig.num(q,"exchange_item_group",0,9):0;}
    public static int exchangeId(JsonObject q){return q.has("exchange_item_id")?NpcAdminConfig.num(q,"exchange_item_id",0,32767):0;}
    public static int exchangeQty(JsonObject q){return q.has("exchange_item_qty")?NpcAdminConfig.num(q,"exchange_item_qty",0,32000):0;}

    public static long costGold(JsonObject q){return q.has("cost_gold")?NpcAdminConfig.num(q,"cost_gold",0,1_000_000_000):0;}
    public static int costGems(JsonObject q){return q.has("cost_gems")?NpcAdminConfig.num(q,"cost_gems",0,1_000_000):0;}
    public static JsonArray materials(JsonObject q){
        if(!q.has("required_items"))return new JsonArray();
        require(q.get("required_items").isJsonArray(),"Danh sách nguyên liệu không hợp lệ.");
        return q.getAsJsonArray("required_items");
    }
    public static void validate(JsonObject q){
        String type=objective(q);require(Set.of("kill","collect","craft").contains(type),"Loại mục tiêu không được hỗ trợ.");
        costGold(q);costGems(q);JsonArray rows=materials(q);require(rows.size()<=20,"Tối đa 20 loại vật phẩm yêu cầu.");
        require(type.equals("kill")||!rows.isEmpty(),"Nhiệm vụ nộp đồ/chế tạo cần ít nhất một nguyên liệu.");
        if(type.equals("craft"))require(q.get("item_group")!=null&&(q.get("item_group").getAsInt()==4||q.get("item_group").getAsInt()==7)&&q.get("item_qty").getAsInt()>0,"Chọn thành phẩm của công thức ở phần thưởng vật phẩm.");
        int exGroup=exchangeGroup(q),exQty=exchangeQty(q),exId=exchangeId(q);int seconds=cookSeconds(q);
        require(exGroup==0&&exQty==0||Set.of(3,4,7,8,9).contains(exGroup)&&exQty>0&&validItem(exGroup,exId),"Vật phẩm đổi quà không hợp lệ.");
        int rank=exchangeNumber(q,"exchange_rank",0,exGroup==9?15:9),color=exchangeNumber(q,"exchange_color",0,exGroup==9?4:5),clazz=exchangeNumber(q,"exchange_clazz",0,3);boolean locked=q.has("exchange_locked")&&NpcAdminConfig.bool(q,"exchange_locked");
        if(exGroup==3||exGroup==8||exGroup==9)require(exQty<=100,"Tối đa 100 trang bị mỗi lần đổi.");
        if(exGroup!=8&&exGroup!=9)require(rank==0&&color==0&&clazz==0&&!locked,"Chỉ đặt cấp/phẩm chất/hệ/khóa cho Tinh Tú hoặc mề đay.");
        if(eventFlow(q)){
            require(type.equals("craft"),"Luồng chế biến/đổi quà chỉ dùng cho nhiệm vụ chế tạo.");
            require(q.get("gold").getAsLong()>0||q.get("gems").getAsInt()>0||q.get("coin").getAsLong()>0||exGroup>0,"Chọn ít nhất một phần quà khi đổi thành phẩm.");
        }else require(seconds==0&&exGroup==0&&exQty==0,"Thời gian và quà đổi chỉ dùng cho nhiệm vụ sự kiện.");
        Set<String> used=new HashSet<>();
        for(JsonElement e:rows){
            require(e.isJsonObject(),"Dòng nguyên liệu không hợp lệ.");JsonObject r=e.getAsJsonObject();
            require(r.keySet().equals(Set.of("group","id","quantity","consume")),"Trường nguyên liệu không hợp lệ.");
            int group=NpcAdminConfig.num(r,"group",4,7),id=NpcAdminConfig.num(r,"id",0,32767);
            NpcAdminConfig.num(r,"quantity",1,32000);NpcAdminConfig.bool(r,"consume");
            require(group==4||group==7,"Nguyên liệu chỉ dùng vật phẩm 4/7.");
            require(validItem(group,id),"Không tìm thấy vật phẩm nguyên liệu.");
            require(used.add(group+":"+id),"Không chọn trùng cùng loại nguyên liệu; gộp số lượng vào một dòng.");
        }
    }
    public static int exchangeNumber(JsonObject q,String key,int min,int max){return q.has(key)?NpcAdminConfig.num(q,key,min,max):0;}
    public static boolean exchangeLocked(JsonObject q){return q.has("exchange_locked")&&NpcAdminConfig.bool(q,"exchange_locked");}
    private static boolean validItem(int group,int id){if(id<0)return false;if(group==4)return id<ItemTemplate4.item.size()&&ItemTemplate4.item.get(id)!=null;if(group==7)return id<ItemTemplate7.item.size()&&ItemTemplate7.item.get(id)!=null;
        return Set.of(3,8,9).contains(group)&&id<ItemTemplate3.item.size()&&ItemTemplate3.item.get(id)!=null&&(group==8?id>=4656&&id<=4675:group==9?id>=4587&&id<=4590:!(id>=4656&&id<=4675)&&!(id>=4587&&id<=4590));}
    public static String name(int group,int id){return !validItem(group,id)?"ID "+id:group==4?ItemTemplate4.item.get(id).getName():group==7?ItemTemplate7.item.get(id).getName():ItemTemplate3.item.get(id).getName();}
    public static String exchangeName(JsonObject q){int group=exchangeGroup(q);String name=name(group,exchangeId(q));return group==8||group==9?name+" cấp "+exchangeNumber(q,"exchange_rank",0,group==8?9:15)+", phẩm chất "+exchangeNumber(q,"exchange_color",0,group==8?5:4):name;}
    static int contributed(JsonObject counts,int group,int id){String key=group+":"+id;return counts.has(key)?NpcAdminConfig.num(counts,key,0,32000):0;}
    static int contribute(JsonObject q,List<Item47> items,JsonObject counts,int row){validate(q);JsonArray rows=materials(q);require(row>=-1&&row<rows.size(),"Dòng nguyên liệu không hợp lệ.");int total=0;
        for(int index=0;index<rows.size();index++){JsonObject r=rows.get(index).getAsJsonObject();if(row>=0&&row!=index)continue;if(!r.get("consume").getAsBoolean()){require(row<0,"Công cụ chỉ cần có trong túi, không nộp.");continue;}
            int group=r.get("group").getAsInt(),id=r.get("id").getAsInt(),paid=contributed(counts,group,id),remaining=r.get("quantity").getAsInt()-paid;require(remaining>=0,"Số nguyên liệu đã góp không hợp lệ.");int take=(int)Math.min(remaining,held(items,group,id));if(take==0)continue;deduct(items,group,id,take);counts.addProperty(group+":"+id,paid+take);total+=take;}
        return total;
    }
    static boolean contributedAll(JsonObject q,JsonObject counts){for(JsonElement e:materials(q)){JsonObject r=e.getAsJsonObject();if(r.get("consume").getAsBoolean()&&contributed(counts,r.get("group").getAsInt(),r.get("id").getAsInt())<r.get("quantity").getAsInt())return false;}return true;}
    static void tools(JsonObject q,List<Item47> items){for(JsonElement e:materials(q)){JsonObject r=e.getAsJsonObject();if(!r.get("consume").getAsBoolean())require(held(items,r.get("group").getAsInt(),r.get("id").getAsInt())>=r.get("quantity").getAsInt(),"Cần có công cụ "+name(r.get("group").getAsInt(),r.get("id").getAsInt())+" trong túi để tự bắt đầu chế biến.");}}
    private static void deduct(List<Item47> items,int group,int id,int qty){for(Iterator<Item47> it=items.iterator();it.hasNext()&&qty>0;){Item47 i=it.next();if(i.category!=group||i.id!=id||i.quantity<=0)continue;int take=Math.min(qty,i.quantity);qty-=take;i.quantity=(short)(i.quantity-take);if(i.quantity==0)it.remove();}}
    private static long held(List<Item47> items,int group,int id){long n=0;for(Item47 i:items)if(i.category==group&&i.id==id)n+=Math.max(0,i.quantity);return n;}
    public static void consume(JsonObject q,List<Item47> items,long gold,long gems){
        validate(q);require(gold>=costGold(q),"Không đủ "+costGold(q)+" vàng phí hoàn thành/chế tạo.");
        require(gems>=costGems(q),"Không đủ "+costGems(q)+" ngọc phí hoàn thành/chế tạo.");
        for(JsonElement e:materials(q)){JsonObject r=e.getAsJsonObject();int group=r.get("group").getAsInt(),id=r.get("id").getAsInt(),quantity=r.get("quantity").getAsInt();long count=held(items,group,id);require(count>=quantity,"Thiếu "+name(group,id)+": có "+count+", cần "+quantity+".");}
        for(JsonElement e:materials(q)){
            JsonObject r=e.getAsJsonObject();if(!r.get("consume").getAsBoolean())continue;
            int group=r.get("group").getAsInt(),id=r.get("id").getAsInt(),remaining=r.get("quantity").getAsInt();
            for(Iterator<Item47> it=items.iterator();it.hasNext()&&remaining>0;){Item47 i=it.next();if(i.category!=group||i.id!=id||i.quantity<=0)continue;int take=Math.min(remaining,i.quantity);i.quantity=(short)(i.quantity-take);remaining-=take;if(i.quantity==0)it.remove();}
        }
    }
    public static void consumeProduct(JsonObject q,List<Item47> items){
        int group=q.get("item_group").getAsInt(),id=q.get("item_id").getAsInt(),quantity=q.get("item_qty").getAsInt();
        require(held(items,group,id)>=quantity,"Cần "+quantity+" "+name(group,id)+" để đổi quà. Hãy giữ đủ thành phẩm trong hành trang.");
        int left=quantity;for(Iterator<Item47> it=items.iterator();it.hasNext()&&left>0;){Item47 i=it.next();if(i.category!=group||i.id!=id||i.quantity<=0)continue;int take=Math.min(left,i.quantity);left-=take;i.quantity=(short)(i.quantity-take);if(i.quantity==0)it.remove();}
    }
    public static JsonObject receipt(JsonObject q){JsonObject o=new JsonObject();JsonArray consumed=new JsonArray();for(JsonElement e:materials(q))if(e.getAsJsonObject().get("consume").getAsBoolean())consumed.add(e.deepCopy());o.add("consumed",consumed);o.addProperty("gold_cost",costGold(q));o.addProperty("gems_cost",costGems(q));return o;}
    public static String describe(Player p,JsonObject q){synchronized(p){
        boolean paid=eventFlow(q)&&q.has("craft_phase")&&Set.of("cooking","product","exchanged").contains(q.get("craft_phase").getAsString());
        StringBuilder b=new StringBuilder();if(isKill(q))b.append("Hạ ").append(q.get("quantity").getAsInt()).append(" quái ID ").append(q.get("mob_id").getAsInt()).append(" tại map ").append(q.get("target_map").getAsInt()).append('.');
        else b.append(objective(q).equals("craft")?"Chế tạo/nấu một mẻ theo công thức.":"Nộp các vật phẩm được yêu cầu.");
        if(objective(q).equals("craft"))b.append("\nThành phẩm: ").append(name(q.get("item_group").getAsInt(),q.get("item_id").getAsInt())).append(" x").append(q.get("item_qty").getAsInt()).append('.');
        if(eventFlow(q))b.append("\nNhận nhiệm vụ > nộp nguyên liệu để chế biến > nhận thành phẩm > đổi quà.\nThời gian chế biến: ").append(cookSeconds(q)).append(" giây. Góp từng phần hoặc góp tất cả đồ đang có; đủ nguyên liệu/công cụ/phí thì tự chế biến. Đã góp thì không hủy mẻ.");
        if(paid)b.append("\nNguyên liệu/phí đã nộp, không cần nộp lại.");
        if(!materials(q).isEmpty())b.append(paid?"\nCông thức của mẻ:":"\nNguyên liệu / công cụ (có/cần):");
        for(JsonElement e:materials(q)){JsonObject r=e.getAsJsonObject();int group=r.get("group").getAsInt(),id=r.get("id").getAsInt();b.append("\n- ").append(name(group,id)).append(": ");if(!paid){if(eventFlow(q)&&r.get("consume").getAsBoolean()){JsonObject counts=q.has("craft_contributed")?q.getAsJsonObject("craft_contributed"):new JsonObject();b.append("đã góp ").append(contributed(counts,group,id)).append('/').append(r.get("quantity").getAsInt()).append(", trong túi ").append(held(p.item.bag47,group,id)).append("; cần ");}else b.append(held(p.item.bag47,group,id)).append('/');}b.append(r.get("quantity").getAsInt()).append(r.get("consume").getAsBoolean()?(paid?" (đã nộp)":eventFlow(q)?" (tiêu hao khi góp)":" (trừ khi hoàn tất)"):" (giữ lại)");}
        if(costGold(q)>0||costGems(q)>0)b.append("\nPhí: ").append(costGold(q)).append(" vàng, ").append(costGems(q)).append(paid?" ngọc (đã nộp).":" ngọc.");
        return b.toString();
    }}
    public static String status(Player p,JsonObject q){if(isKill(q))return q.get("progress").getAsInt()+"/"+q.get("quantity").getAsInt()+" quái";synchronized(p){boolean ready=p.get_vang()>=costGold(q)&&p.getNgocBalance()>=costGems(q);for(JsonElement e:materials(q)){JsonObject r=e.getAsJsonObject();ready&=held(p.item.bag47,r.get("group").getAsInt(),r.get("id").getAsInt())>=r.get("quantity").getAsInt();}return ready?"đủ nguyên liệu/phí":"còn thiếu nguyên liệu/phí";}}
    public static JsonArray presets(){JsonArray out=new JsonArray();if(!validItem(4,28)||!validItem(4,29)||!validItem(4,89))return out;for(int product:new int[]{31,32})if(validItem(4,product)){
        JsonObject q=new JsonObject();q.addProperty("name",name(4,product)+" · công thức source");q.addProperty("objective","craft");q.addProperty("event_flow",true);q.addProperty("craft_seconds",300);q.addProperty("cost_gold",product==31?100000:0);q.addProperty("cost_gems",product==32?50:0);q.addProperty("item_group",4);q.addProperty("item_id",product);q.addProperty("item_name",name(4,product));q.addProperty("item_qty",1);JsonArray items=new JsonArray();for(int id:new int[]{28,29,89}){JsonObject r=new JsonObject();r.addProperty("group",4);r.addProperty("id",id);r.addProperty("name",name(4,id));r.addProperty("quantity",20);r.addProperty("consume",true);items.add(r);}q.add("required_items",items);out.add(q);
    }return out;}
    private static void require(boolean b,String m){if(!b)throw new IllegalArgumentException(m);}
}
