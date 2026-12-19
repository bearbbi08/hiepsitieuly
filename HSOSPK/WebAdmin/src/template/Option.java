package template;

import core.Util;

public class Option {

    private static final int[] parafterupdate
            = new int[]{1, 110, 120, 130, 140, 150, 160, 172, 184, 196, 208, 220, 235, 250, 265, 280};
    public byte id;
    public int param;
    private short idItem;

    public Option(int id, int param, short iditem) {
        this.id = (byte) id;
        this.param = param;
        this.idItem = iditem;
    }
//        public Option(int id, int param) {
//		this.id = (byte) id;
//		this.param = param;
//	}

    public Option(int id, int param) {
        this.id = (byte) id;
        this.param = param;
    }

    public static Option createOpItemStar(int idOption, short idItem) {
        Option newOP;
        switch (idOption) {
            case -115, -103, -88, -87 ->
                newOP = new Option(idOption, 180000, idItem);
            case 129 ->
                newOP = new Option(idOption, 10000, idItem);
            case 130 -> {
                short temp = (short) Util.nextInt(100, 400);
                if (Util.nextInt(20) == 1) {
                    temp = (short) Util.nextInt(100, 900);
                }
                newOP = new Option(idOption, temp, idItem);
            }
            default ->
                newOP = new Option(idOption, Util.random(100, 200), idItem);
        }
        return newOP;
    }

    public static int characterLimitsVersion(){return 1;}
    private static int safeParam(long value){return (int)Math.max(Integer.MIN_VALUE,Math.min(2_000_000_000L,value));}
    public int getParam(int tier) {
        if((id>=100&&id<=107)||(id>=58&&id<=60)||Helps.CheckItem.isArmor(idItem))return param;
        if(Helps.CheckItem.isMeDay(idItem))return getParamMD(tier);
        if(tier==0)return param;
        long value=param;
        if((id>=29&&id<=36)||(id>=16&&id<=22)||id==41)return safeParam(value+20L*tier);
        if(id>=23&&id<=26)return safeParam(value+tier);
        if(id==42)return safeParam(value+400L*tier);
        if((id>=7&&id<=13)||id==15||id==27||id==28)return safeParam(value+100L*tier);
        if((id==37||id==38)&&tier<9)return 1;
        tier=Math.max(0,Math.min(tier,15));
        if((id>=0&&id<=6)||id==14||id==40)return safeParam(parafterupdate[tier]*value/100L);
        return safeParam(value);
    }
    public int getParamMD(int tier) {
        if(tier==0)return param;
        if(id==37||id==38)return 1;
        long value=param;
        if(id>=0&&id<=6)return safeParam(value+(long)(value*tier*0.33));
        if(id==81||id==86||id==88||id==77||id==79)return safeParam((long)(value*tier*0.3));
        if(id==85||id==87||id==80||id==82)return safeParam((long)(value*tier*0.031));
        if(id==78||id==76)return safeParam((long)(value*tier*0.1));
        if((id>=76&&id<=89)||id==97||id==98||id==95)return safeParam((long)(value*tier*0.07));
        if((id>=29&&id<=36)||(id>=16&&id<=22)||id==41)return safeParam(value+50L*tier);
        if(id>=23&&id<=26)return safeParam(value+tier);
        if(id==42)return safeParam(value+400L*tier);
        if(id>=7&&id<=13)return safeParam(value*tier);
        if(id==15||id==27||id==28)return safeParam(value+100L*tier);
        tier=Math.max(0,Math.min(tier,15));
        if((id>=0&&id<=6)||id==14||id==40)return safeParam(parafterupdate[tier]*value/100L);
        return safeParam(value);
    }

    public void setParam(int param) {
        this.param = param;
    }
}
