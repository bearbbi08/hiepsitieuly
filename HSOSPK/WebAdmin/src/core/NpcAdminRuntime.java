package core;
import client.Player;
import com.google.gson.*;
import io.*;
import map.Vgo;
import java.util.*;

/** Server-side menu contexts expire and cannot be replayed for another NPC. */
public final class NpcAdminRuntime {
 private record Choice(String label,String kind,String value,JsonObject data){}
 private record Intent(Player player,int map,int npc,String revision,long expires,List<Choice> choices){}
 private record Alias(Player player,int map,int source,int target,String revision,long expires){}
 private static final java.util.Map<Session,Intent> intents=new WeakHashMap<>();
 private static final java.util.Map<Session,Alias> aliases=new WeakHashMap<>();
 private static final ThreadLocal<Boolean> nativeCall=ThreadLocal.withInitial(()->false);
 private NpcAdminRuntime(){}public static int version(){return 5;}
 public static boolean near(Player p,int id){NpcAdminConfig.Raw r=p==null||p.map==null?null:NpcAdminConfig.effective(p.map.map_id,id);return r!=null&&Math.abs(r.x()-p.x)<150&&Math.abs(r.y()-p.y)<150;}
 public static boolean hub(Player p,int id){return hubAction(p,id,"any");}
 public static boolean hubAction(Player p,int id,String area){if(p==null||!p.isOwner||p.isSquire||!near(p,id))return false;JsonObject n=NpcAdminConfig.managed(p.map.map_id,id);if(n==null||!n.get("enabled").getAsBoolean()||!n.get("mode").getAsString().equals("custom"))return false;for(JsonElement e:n.getAsJsonArray("menus")){String kind=e.getAsJsonObject().get("kind").getAsString();if(kind.equals("quests")||kind.equals("quest_"+area)||area.equals("any")&&Set.of("quest_info","quest_contribute","quest_exchange").contains(kind))return true;}return false;}
 public static Message decorate(Player p,Message message){if(p==null||p.map==null)return message;try{List<NpcAdminConfig.Raw> rows=NpcAdminConfig.decode(message.getData()),out=new ArrayList<>();boolean changed=false;for(var raw:rows){JsonObject n=NpcAdminConfig.managed(p.map.map_id,raw.id());if(n==null)out.add(raw);else{changed=true;if(n.get("enabled").getAsBoolean())out.add(raw.edit(n));}}if(!changed)return message;Message m=new Message(-50);m.writer().write(NpcAdminConfig.encode(out));return m;}catch(Exception unsupported){return message;}}
 public static void sendAdded(Player p)throws java.io.IOException{List<NpcAdminConfig.Raw> rows=NpcAdminConfig.added(p.map.map_id);if(rows.isEmpty())return;Message m=new Message(-50);m.writer().write(NpcAdminConfig.encode(rows));p.conn.addmsg(m);m.cleanup();}
 public static boolean nativeAllowed(Session s,int id){synchronized(aliases){Alias a=aliases.get(s);return a!=null&&a.player==s.p&&a.target==id&&a.map==s.p.map.map_id&&System.currentTimeMillis()<a.expires&&near(s.p,a.source)&&NpcAdminConfig.revision().equals(a.revision);}}
 public static boolean request(Session s,int id)throws java.io.IOException{if(nativeCall.get())return false;synchronized(intents){intents.remove(s);}synchronized(aliases){aliases.remove(s);}JsonObject n=NpcAdminConfig.managed(s.p.map.map_id,id);if(n==null)return false;if(!n.get("enabled").getAsBoolean()||n.get("mode").getAsString().equals("disabled")){notice(s,"NPC hiện không hoạt động.");return true;}if(n.get("mode").getAsString().equals("inherit"))return false;if(!s.p.isOwner||s.p.isSquire||!near(s.p,id)){notice(s,"Đến gần NPC bằng nhân vật chính.");return true;}List<Choice> rows=new ArrayList<>();for(JsonElement e:n.getAsJsonArray("menus")){JsonObject m=e.getAsJsonObject();rows.add(new Choice(m.get("label").getAsString(),m.get("kind").getAsString(),"",m));}show(s,id,rows);return true;}
 public static boolean reply(Session s,int npc,int menu,int index)throws java.io.IOException{
  if(menu!=110){JsonObject n=npc<0?NpcAdminConfig.managed(s.p.map.map_id,npc):null;if(n!=null&&(!n.get("enabled").getAsBoolean()||!n.get("mode").getAsString().equals("inherit"))&&!nativeAllowed(s,npc)){notice(s,"Mở lại menu NPC để tiếp tục.");return true;}return false;}
  Intent context;synchronized(intents){context=intents.remove(s);}if(context==null||context.player!=s.p||context.npc!=npc||context.map!=s.p.map.map_id||index<0||index>=context.choices.size()||System.currentTimeMillis()>context.expires||!near(s.p,npc)||!NpcAdminConfig.revision().equals(context.revision)){notice(s,"Menu NPC hết hạn hoặc đã thay đổi. Mở lại menu.");return true;}Choice c=context.choices.get(index);
  try{switch(c.kind){
   case "message"->notice(s,c.data.get("text").getAsString());
   case "quests"->quests(s,npc,0);
   case "page"->information(s,npc,Integer.parseInt(c.value));
   case "quest_info"->information(s,npc,0);
   case "quest_contribute"->contributions(s,npc,0);
   case "quest_exchange"->exchange(s,npc);
   case "contribute_page"->contributions(s,npc,Integer.parseInt(c.value));
   case "quest_detail"->{JsonObject q=NpcAdminConfig.quest(c.value);if(q==null)throw new IllegalArgumentException("Nhiệm vụ đã bị xóa.");information(s,npc,0);notice(s,q.get("title").getAsString()+"\n"+q.get("text").getAsString()+"\n"+NpcQuestRecipe.describe(s.p,q)+"\n"+rewards(q)+"\nĐóng thông báo để trở lại Thông tin nhiệm vụ. Nếu đủ điều kiện, chọn Nhận nhiệm vụ: "+q.get("title").getAsString()+".");}
   case "active_info"->{JsonObject q=NpcQuestRuntime.current(s.p);if(q==null||!q.get("run_id").getAsString().equals(c.value))throw new IllegalArgumentException("Nhiệm vụ đang nhận đã thay đổi.");information(s,npc,0);notice(s,q.get("title").getAsString()+"\n"+q.get("text").getAsString()+"\n"+NpcQuestRecipe.describe(s.p,q)+(NpcQuestRecipe.eventFlow(q)?"\n"+NpcCraftRuntime.details(q)+"\n"+rewards(q):""));}
   case "accept"->{NpcQuestRuntime.accept(s.p,c.value,npc);quests(s,npc,0);}
   case "craft_start"->{NpcCraftRuntime.start(s.p,c.value,npc);contributions(s,npc,0);}
   case "craft_receive"->{NpcCraftRuntime.receive(s.p,c.value,npc);contributions(s,npc,0);}
   case "craft_contribute"->{NpcCraftRuntime.contribute(s.p,c.value,npc,c.data.get("row").getAsInt());contributions(s,npc,0);}
   case "craft_exchange"->{NpcCraftRuntime.exchange(s.p,c.value,npc);quests(s,npc,0);}
   case "craft_wait"->{JsonObject q=NpcQuestRuntime.current(s.p);if(q==null||!q.get("run_id").getAsString().equals(c.value))throw new IllegalArgumentException("Nhiệm vụ đã thay đổi.");notice(s,NpcCraftRuntime.details(q));contributions(s,npc,0);}
   case "claim"->{NpcQuestRuntime.claim(s.p,c.value,npc);quests(s,npc,0);}
   case "cancel_ask"->show(s,npc,List.of(new Choice("Xác nhận hủy","cancel",c.value,null),new Choice("Giữ nhiệm vụ","quests","",null)));
   case "cancel"->{NpcQuestRuntime.cancel(s.p,c.value,npc);quests(s,npc,0);}
   case "native"->{int target=NpcAdminConfig.FEATURES.get(c.data.get("feature").getAsString());synchronized(aliases){aliases.put(s,new Alias(s.p,s.p.map.map_id,npc,target,NpcAdminConfig.revision(),System.currentTimeMillis()+60000));}Message m=new Message(0);m.writer().writeByte(target);nativeCall.set(true);try{MenuController.request_menu(s,new Message((byte)0,m.getData()));}finally{nativeCall.remove();}}
   case "teleport"->{Vgo v=new Vgo();v.id_map_go=(short)c.data.get("map_id").getAsInt();v.x_new=(short)c.data.get("x").getAsInt();v.y_new=(short)c.data.get("y").getAsInt();v.x_old=s.p.x;v.y_old=s.p.y;s.p.change_map(s.p,v);}
   default->throw new IllegalArgumentException("Chức năng NPC không hợp lệ.");
  }}catch(IllegalArgumentException e){notice(s,e.getMessage());}catch(Exception e){System.err.println("NPC action: "+e.getClass().getSimpleName());notice(s,"Chưa xác nhận được thao tác. Kiểm tra nhiệm vụ, Coin và hành trang trước khi thử lại.");}return true;
 }
 private static String rewards(JsonObject q){boolean event=NpcQuestRecipe.eventFlow(q);String result=(event?"Quà khi đổi thành phẩm: ":"Thưởng: ")+q.get("gold").getAsLong()+" vàng, "+q.get("gems").getAsInt()+" ngọc, "+q.get("coin").getAsLong()+" Coin.";int group=event?NpcQuestRecipe.exchangeGroup(q):q.get("item_group").getAsInt(),id=event?NpcQuestRecipe.exchangeId(q):q.get("item_id").getAsInt(),qty=event?NpcQuestRecipe.exchangeQty(q):q.get("item_qty").getAsInt();if(group>0)result+=" "+(event?NpcQuestRecipe.exchangeName(q):NpcQuestRecipe.name(group,id))+" x"+qty;return result;}
 private static void quests(Session s,int npc,int page)throws java.io.IOException{
  List<Choice> rows=new ArrayList<>();if(hubAction(s.p,npc,"info"))rows.add(new Choice("Thông tin nhiệm vụ","quest_info","",null));if(hubAction(s.p,npc,"contribute"))rows.add(new Choice("Góp nguyên liệu / nhận thành phẩm","quest_contribute","",null));if(hubAction(s.p,npc,"exchange"))rows.add(new Choice("Đổi quà","quest_exchange","",null));show(s,npc,rows);
 }
 private static JsonObject text(String value){JsonObject out=new JsonObject();out.addProperty("text",value);return out;}
 private static void information(Session s,int npc,int page)throws java.io.IOException{
  List<Choice> rows=new ArrayList<>();JsonObject current=NpcQuestRuntime.current(s.p);
  if(current!=null){String run=current.get("run_id").getAsString();rows.add(new Choice("Đã nhận: "+current.get("title").getAsString(),"active_info",run,null));if(!NpcQuestRecipe.eventFlow(current)||current.get("craft_phase").getAsString().equals("gathering"))rows.add(new Choice("Hủy nhiệm vụ chưa góp nguyên liệu","cancel_ask",run,null));}
  List<JsonObject> available=NpcAdminConfig.quests(s.p.map.map_id,npc);int pageSize=3,start=Math.max(0,page)*pageSize;
  for(int i=start;i<Math.min(start+pageSize,available.size());i++){
   JsonObject q=available.get(i);String title=q.get("title").getAsString(),id=q.get("id").getAsString();
   if(current==null){String reason=NpcQuestRuntime.acceptBlock(s.p,q);rows.add(reason.isEmpty()?new Choice("Nhận nhiệm vụ: "+title,"accept",id,null):new Choice(reason+": "+title,"message","",text(reason+". "+title)));}
   rows.add(new Choice("Xem yêu cầu: "+title,"quest_detail",id,null));
  }
  if(available.isEmpty()&&current==null)rows.add(new Choice("Chưa có nhiệm vụ đang mở","message","",text("NPC này chưa có nhiệm vụ đang mở. Kiểm tra NPC được gắn với nhiệm vụ và trạng thái Mở cho người chơi nhận trên admin.")));
  if(start+pageSize<available.size())rows.add(new Choice("Trang tiếp","page",String.valueOf(page+1),null));if(page>0)rows.add(new Choice("Trang đầu","page","0",null));rows.add(new Choice("Về các mục nhiệm vụ","quests","",null));show(s,npc,rows);
 }
 private static void contributions(Session s,int npc,int page)throws java.io.IOException{
  JsonObject q=NpcQuestRuntime.current(s.p);List<Choice> rows=new ArrayList<>();if(q==null||!NpcQuestRecipe.eventFlow(q)){notice(s,"Nhận nhiệm vụ chế biến trong Thông tin nhiệm vụ trước khi góp nguyên liệu.");quests(s,npc,0);return;}
  String run=q.get("run_id").getAsString(),phase=q.get("craft_phase").getAsString();notice(s,NpcQuestRecipe.describe(s.p,q)+"\n"+NpcCraftRuntime.details(q));
  if(phase.equals("gathering")||phase.equals("contributing")){
   JsonObject all=new JsonObject();all.addProperty("row",-1);rows.add(new Choice("Góp tất cả nguyên liệu đang có","craft_contribute",run,all));JsonArray materials=NpcQuestRecipe.materials(q);List<Choice> individual=new ArrayList<>();JsonObject counts=q.has("craft_contributed")?q.getAsJsonObject("craft_contributed"):new JsonObject();
   for(int i=0;i<materials.size();i++){JsonObject r=materials.get(i).getAsJsonObject();if(!r.get("consume").getAsBoolean())continue;int group=r.get("group").getAsInt(),id=r.get("id").getAsInt(),paid=NpcQuestRecipe.contributed(counts,group,id),goal=r.get("quantity").getAsInt();if(paid>=goal)continue;JsonObject data=new JsonObject();data.addProperty("row",i);individual.add(new Choice("Góp "+NpcQuestRecipe.name(group,id)+" ("+paid+"/"+goal+")","craft_contribute",run,data));}
   int start=Math.max(0,page)*6;rows.addAll(individual.subList(Math.min(start,individual.size()),Math.min(start+6,individual.size())));if(start+6<individual.size())rows.add(new Choice("Nguyên liệu tiếp","contribute_page",String.valueOf(page+1),null));if(page>0)rows.add(new Choice("Nguyên liệu đầu","contribute_page","0",null));
  }else if(phase.equals("cooking"))rows.add(new Choice(q.get("craft_ready").getAsBoolean()?"Nhận thành phẩm đã chế biến":NpcCraftRuntime.status(q),q.get("craft_ready").getAsBoolean()?"craft_receive":"craft_wait",run,null));
  else if(phase.equals("product"))rows.add(new Choice("Mở Đổi quà","quest_exchange","",null));
  rows.add(new Choice("Về các mục nhiệm vụ","quests","",null));show(s,npc,rows);
 }
 private static void exchange(Session s,int npc)throws java.io.IOException{
  JsonObject q=NpcQuestRuntime.current(s.p);if(q==null){notice(s,"Chưa có nhiệm vụ đang làm. Nhận nhiệm vụ tại Thông tin nhiệm vụ trước.");quests(s,npc,0);return;}String run=q.get("run_id").getAsString();List<Choice> rows=new ArrayList<>();
  if(NpcQuestRecipe.eventFlow(q)){notice(s,rewards(q)+"\nMỗi lượt đổi tiêu hao "+q.get("item_qty").getAsInt()+" "+NpcQuestRecipe.name(q.get("item_group").getAsInt(),q.get("item_id").getAsInt())+".\n"+NpcCraftRuntime.status(q));if(q.get("craft_phase").getAsString().equals("product"))rows.add(new Choice("Đổi thành phẩm lấy quà","craft_exchange",run,null));}
  else rows.add(new Choice("Hoàn tất: "+q.get("title").getAsString()+" ("+NpcQuestRecipe.status(s.p,q)+")","claim",run,null));rows.add(new Choice("Về các mục nhiệm vụ","quests","",null));show(s,npc,rows);
 }
 /** Plain OK closes the information layer; type 15 would trigger the client's arena command. */
 public static void notice(Session session,String value)throws java.io.IOException{Message message=new Message(37);message.writer().writeUTF(value);message.writer().writeUTF("");message.writer().writeByte(0);session.addmsg(message);message.cleanup();}
 private static void show(Session s,int npc,List<Choice> rows)throws java.io.IOException{if(rows.isEmpty()){notice(s,"NPC chưa có nhiệm vụ/chức năng đang mở.");return;}synchronized(intents){intents.put(s,new Intent(s.p,s.p.map.map_id,npc,NpcAdminConfig.revision(),System.currentTimeMillis()+60000,List.copyOf(rows)));}MenuController.send_menu_select(s,npc,rows.stream().map(Choice::label).toArray(String[]::new),(byte)110);}
}
