package core;
import Helps.ItemStar;
import com.google.gson.*;
import template.Item3;
import template.ItemTemplate3;
import template.Option;
import java.util.*;

/** Uses the original crafting and successful-upgrade formulas. */
public final class GiftEquipment {
 private GiftEquipment() { }
 public static Item3 special(JsonObject row) {
  int group=number(row,"group",8,9),id=number(row,"id",0,32767),rank=number(row,"rank",0,group==8?9:15),color=number(row,"color",0,group==8?5:4);
  ItemTemplate3 t=template(id);
  if(group==8) { require(id>=4656&&id<=4675,"ID không phải trang bị Tinh Tú.");int clazz=number(row,"clazz",0,3);return star((short)id,(byte)(t.getClazz()==4?clazz:t.getClazz()),(byte)color,rank); }
  require(id>=4587&&id<=4590,"ID không phải mề đay.");return medal((short)id,(byte)color,rank);
 }
 public static Item3 standard(int id) {
  ItemTemplate3 t=template(id);Item3 it=new Item3();it.id=(short)id;it.name=t.getName();it.clazz=t.getClazz();it.type=t.getType();it.level=t.getLevel();it.icon=t.getIcon();it.color=t.getColor();it.part=t.getPart();it.op=new ArrayList<>();for(Option o:t.getOp())it.op.add(new Option(o.id,o.param,it.id));return it;
 }
 private static ItemTemplate3 template(int id) { require(id>=0&&id<ItemTemplate3.item.size()&&ItemTemplate3.item.get(id)!=null&&ItemTemplate3.item.get(id).getId()==id,"Không tìm thấy mẫu trang bị.");return ItemTemplate3.item.get(id); }
 public static Item3 star(short id_item,byte clazz,byte color,int rank) {
  require(id_item>=4656&&id_item<=4675&&clazz>=0&&clazz<=3&&color>=0&&color<=5&&rank>=0&&rank<=9,"Thông số Tinh Tú không hợp lệ.");
  List<Option> ops=ItemStar.GetOpsItemStar(clazz,template(id_item).getType(),0);require(ops!=null&&!ops.isEmpty(),"Thiếu chỉ số Tinh Tú cấp gốc.");
Item3 itbag = new Item3();
itbag.id = id_item;
itbag.name = ItemTemplate3.item.get(id_item).getName();
itbag.clazz = ItemTemplate3.item.get(id_item).getClazz();
itbag.type = ItemTemplate3.item.get(id_item).getType();
itbag.level = 45;
itbag.icon = ItemTemplate3.item.get(id_item).getIcon();
itbag.op = new ArrayList<>();
for (Option o : ops) {
    int pr = o.getParam(0);
    int pr1 = (int) (pr * color * 0.25);
    if ((o.id >= 58 && o.id <= 60) || (o.id >= 100 && o.id <= 107)) {
        itbag.op.add(new Option(o.id, pr, itbag.id));
    } else if (o.id == 37 || o.id == 38) {
        itbag.op.add(new Option(o.id, 2, itbag.id));
    } else {
        itbag.op.add(new Option(o.id, pr1, itbag.id));
    }
}
int[] opAo = {-111, -110, -109, -108, -107};
int[] opNon = {-102, -113, -105};
int[] opVK = {-101, -113, -86, -84, -82, -80};
int[] opNhan = {-89, -87, -104, -86, -84, -82, -80};
int[] opDayChuyen = {-87, -105, -103, -91};
int[] opGang = {-89, -103, -91};
int[] opGiay = {-104, -103, -91};

if (color == 4) {
    if (itbag.type == 0 || itbag.type == 1) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opAo[Util.nextInt(opAo.length)];
            int opid2 = opAo[Util.nextInt(opAo.length)];
            while (opid1 == opid2) {
                opid1 = opAo[Util.nextInt(opAo.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 2) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opNon[Util.nextInt(opNon.length)];
            int opid2 = opNon[Util.nextInt(opNon.length)];
            while (opid1 == opid2) {
                opid1 = opNon[Util.nextInt(opNon.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 3) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opGang[Util.nextInt(opGang.length)];
            int opid2 = opGang[Util.nextInt(opGang.length)];
            while (opid1 == opid2) {
                opid1 = opGang[Util.nextInt(opGang.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 4) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opNhan[Util.nextInt(opNhan.length)];
            int opid2 = opNhan[Util.nextInt(opNhan.length)];
            while (opid1 == opid2) {
                opid1 = opNhan[Util.nextInt(opNhan.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 5) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            int opid2 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            while (opid1 == opid2) {
                opid1 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 6) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opGiay[Util.nextInt(opGiay.length)];
            int opid2 = opGiay[Util.nextInt(opGiay.length)];
            while (opid1 == opid2) {
                opid1 = opGiay[Util.nextInt(opGiay.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type > 6) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opVK[Util.nextInt(opVK.length)];
            int opid2 = opVK[Util.nextInt(opVK.length)];
            while (opid1 == opid2) {
                opid1 = opVK[Util.nextInt(opVK.length)];
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    }
} else if (color == 5) {
    if (itbag.type == 0 || itbag.type == 1) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opAo[Util.nextInt(opAo.length)];
            int opid2 = opAo[Util.nextInt(opAo.length)];
            int opid3 = opAo[Util.nextInt(opAo.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opAo[Util.nextInt(opAo.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opAo[Util.nextInt(opAo.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opAo[Util.nextInt(opAo.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 2) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opNon[Util.nextInt(opNon.length)];
            int opid2 = opNon[Util.nextInt(opNon.length)];
            int opid3 = opNon[Util.nextInt(opNon.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opNon[Util.nextInt(opNon.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opNon[Util.nextInt(opNon.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opNon[Util.nextInt(opNon.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 3) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opGang[Util.nextInt(opGang.length)];
            int opid2 = opGang[Util.nextInt(opGang.length)];
            int opid3 = opGang[Util.nextInt(opGang.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opGang[Util.nextInt(opGang.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opGang[Util.nextInt(opGang.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opGang[Util.nextInt(opGang.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 4) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opNhan[Util.nextInt(opNhan.length)];
            int opid2 = opNhan[Util.nextInt(opNhan.length)];
            int opid3 = opNhan[Util.nextInt(opNhan.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opNhan[Util.nextInt(opNhan.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opNhan[Util.nextInt(opNhan.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opNhan[Util.nextInt(opNhan.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 5) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            int opid2 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            int opid3 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opDayChuyen[Util.nextInt(opDayChuyen.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type == 6) {
        int percent = Util.nextInt(0, 100);
        if (percent > 85) {
            int opid1 = opGiay[Util.nextInt(opGiay.length)];
            int opid2 = opGiay[Util.nextInt(opGiay.length)];
            int opid3 = opGiay[Util.nextInt(opGiay.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opGiay[Util.nextInt(opGiay.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opGiay[Util.nextInt(opGiay.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opGiay[Util.nextInt(opGiay.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    } else if (itbag.type > 7) {
        int percent = Util.nextInt(0, 100);
        if (percent > 90) {
            int opid1 = opVK[Util.nextInt(opVK.length)];
            int opid2 = opVK[Util.nextInt(opVK.length)];
            int opid3 = opVK[Util.nextInt(opVK.length)];
            while ((opid1 == opid2) || (opid1 == opid3)) {
                opid1 = opVK[Util.nextInt(opVK.length)];
            }
            while ((opid2 == opid1) || (opid2 == opid3)) {
                opid2 = opVK[Util.nextInt(opVK.length)];
            }
            while ((opid3 == opid2) || (opid1 == opid3)) {
                opid3 = opVK[Util.nextInt(opVK.length)];
            }
            if (percent > 95) {
                itbag.op.add(Option.createOpItemStar(opid3, itbag.id));
            }
            itbag.op.add(Option.createOpItemStar(opid1, itbag.id));
            itbag.op.add(Option.createOpItemStar(opid2, itbag.id));
        } else {
            int opid = opGiay[Util.nextInt(opGiay.length)];
            itbag.op.add(Option.createOpItemStar(opid, itbag.id));
        }
    }
}
if (color >= 3) {
    itbag.op.add(Option.createOpItemStar(129, itbag.id));
    itbag.op.add(Option.createOpItemStar(130, itbag.id));
}

itbag.color = color;
itbag.part = ItemTemplate3.item.get(id_item).getPart();
itbag.tier = 0;
itbag.time_use = 0;
itbag.islock = false;
  Item3 temp=itbag;
  for(int step=0;step<rank;step++) {
   ops=ItemStar.GetOpsItemStarUpgrade(clazz,temp.type,temp.id,temp.tierStar+1,temp.op);
   require(ops!=null&&!ops.isEmpty(),"Chưa có chỉ số Tinh Tú cho cấp đã chọn.");
temp.tierStar++;
temp.level = Helps.ItemStar.GetLevelItemStar(temp.tierStar);
temp.op.clear();
temp.UpdateName();
for (Option o : ops) {
    int pr = o.getParam(0);
    if ((o.id >= 58 && o.id <= 60) || (o.id >= 100 && o.id <= 107)) {
        temp.op.add(new Option(o.id, pr, temp.id));
    } else if (o.id == 37 || o.id == 38) {
        temp.op.add(new Option(o.id, 2, temp.id));
    } else if (o.id == -115 || o.id == -103 || o.id == -88 || o.id == -87) {
        temp.op.add(new Option(o.id, pr - 3000, temp.id));
    } else if (o.id == -127 || o.id == -126) {
        temp.op.add(new Option(o.id, pr, temp.id));
    } else if (o.id < -70) {
        int pr1 = (int) (pr + (int) temp.color * 5.067);
        int pr2 = (int) (pr + (int) temp.color * 5.767);
        temp.op.add(new Option(o.id, Util.random(pr1, pr2), temp.id));
    } else {
        int pr1 = (int) (pr * temp.color * 0.25);
        temp.op.add(new Option(o.id, pr1, temp.id));
    }
}
  }
  temp.UpdateName();return temp;
 }
 public static Item3 medal(short id,byte color,int rank) {
  require(id>=4587&&id<=4590&&color>=0&&color<=4&&rank>=0&&rank<=15,"Thông số mề đay không hợp lệ.");
  Item3 it=standard(id);it.color=color;it.level=1;it.tier=0;it.tierStar=0;it.op=new ArrayList<>();
  int[] low={300,300,300,400,600},high={400,400,500,600,800},min={1,1,4,6,8},max={4,5,7,8,11};
  byte count=(byte)Util.random(min[color],max[color]);it.op.add(new Option(Util.random(0,5),Util.random(low[color],high[color]),id));it.op.add(new Option(96,count,id));
  for(int step=0;step<rank;step++){it.tier++;it=Helps.medal.Upgare_Medal(it);}
  it.UpdateName();return it;
 }
 public static int number(JsonObject o,String name,int min,int max) {
  JsonElement v=o.get(name);require(v!=null&&v.isJsonPrimitive()&&v.getAsJsonPrimitive().isNumber()&&v.getAsString().matches("[0-9]{1,10}"),"Trường "+name+" phải là số nguyên.");long n=v.getAsLong();require(n>=min&&n<=max,"Trường "+name+" ngoài giới hạn.");return(int)n;
 }
 public static void require(boolean test,String message){if(!test)throw new IllegalArgumentException(message);}
}
