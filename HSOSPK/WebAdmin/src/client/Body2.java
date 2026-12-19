/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package client;

import ai.Bot;
import core.Manager;
import core.Service;
import core.Util;
import event_daily.ChiemThanhManager;

import java.io.IOException;
import java.util.ArrayList;

import map.Map;
import map.MapService;
import template.EffTemplate;
import template.Item3;
import template.Kham_template;
import template.MainObject;
import template.Option;
import template.Option_pet;
import template.StrucEff;

/**
 * @author chien
 */
public class Body2 extends MainObject {

    @Override public int total_item_param(int id){return core.CharacterStatLimits.option(id,itemParamRaw(id));}
    @Override public int total_skill_param(int id){return core.CharacterStatLimits.option(id,skillParamRaw(id));}
    private Player p;
    public static int characterLimitsVersion(){return 1;}
    public int statPoint(int index){return get_point(index);}
    @Override public int get_param_view_in4(int type){if(type>=29&&type<=32)return core.CharacterStatLimits.combined(p,type);return core.CharacterStatLimits.option(type,super.get_param_view_in4(type));}


    protected void SetPlayer(Player p) {
        if (this.p != null) {
            return;
        }
        this.p = p;
        kham = new Kham_template();
        MainEff = new ArrayList<>();
        Eff_me_kham = new ArrayList<>();
        Eff_Tinh_Tu = new ArrayList<>();
    }

    @Override
    public boolean isPlayer() {
        return true;
    }

    private int get_point(int i) {
        long point = 0;
        switch (i) {
            case 1: {
                point += (long) p.point1 + get_plus_point(23);
                break;
            }
            case 2: {
                point += (long) p.point2 + get_plus_point(24);
                break;
            }
            case 3: {
                point += (long) p.point3 + get_plus_point(25);
                break;
            }
            case 4: {
                point += (long) p.point4 + get_plus_point(26);
                break;
            }
        }
        return core.CharacterStatLimits.cap("point_"+i,point);
    }

    public int get_plus_point(int i) {
        long param = 0;
        switch (i) {
            case 23: {
                param += itemParamRaw(i);
                EffTemplate ef = p.get_EffDefault(23);
                if (ef != null) {
                    param += ((long) p.point1 * (ef.param / 100)) / 100;
                }
                for (Pet temp : p.mypet) {
                    if (temp.is_follow) {
                        for (Option_pet op : temp.op) {
                            if (op.id == 23) {
                                param += op.param;
                                break;
                            }
                        }
                        break;
                    }
                }
                break;
            }
            case 24: {
                param += itemParamRaw(i);
                for (Pet temp : p.mypet) {
                    if (temp.is_follow) {
                        for (Option_pet op : temp.op) {
                            if (op.id == 24) {
                                param += op.param;
                                break;
                            }
                        }
                        break;
                    }
                }
                break;
            }
            case 25: {
                param += itemParamRaw(i);
                for (Pet temp : p.mypet) {
                    if (temp.is_follow) {
                        for (Option_pet op : temp.op) {
                            if (op.id == 25) {
                                param += op.param;
                                break;
                            }
                        }
                        break;
                    }
                }
                break;
            }
            case 26: {
                param += itemParamRaw(i);
                for (Pet temp : p.mypet) {
                    if (temp.is_follow) {
                        for (Option_pet op : temp.op) {
                            if (op.id == 26) {
                                param += op.param;
                                break;
                            }
                        }
                        break;
                    }
                }
                break;
            }
        }
        return core.CharacterStatLimits.option(i,param);
    }

    private int itemParamRaw(int id) {
        long param = core.AssetEditor.petBonus(p,id) + core.MountStatsConfig.option(p,id);
        if(id==27)param+=core.MountStatsConfig.bonus(p,"hp_bp");
        if(id==15)param+=core.MountStatsConfig.bonus(p,"def_bp");
        if(id>=7&&id<=13)param+=core.MountStatsConfig.bonus(p,"damage_bp");
        for (int i = 0; i < p.item.wear.length; i++) {
            Item3 temp = p.item.wear[i];
            if (temp != null) {
                if (p.level < temp.level) {
                    continue;
                }
                for (Option op : temp.op) {
                    if (op.id == (byte) id) {
                        param += op.getParam(temp.tier);
                    }
                }
            }
        }
        return (int)Math.max(0,Math.min(2_000_000_000L,param));
    }

    @Override
    public int get_HpMax() {
        long hpm = (int) (2500 * Manager.ratio_hp);
        switch (p.clazz) {
            case 0: {
                hpm += (550 + get_point(3) * 320L);
                break;
            }
            case 1: {
                hpm += (get_point(3) * 300L);
                break;
            }
            case 2: {
                hpm += (50 + get_point(3) * 310L);
                break;
            }
            case 3: {
                hpm += (120 + get_point(3) * 300L);
                break;
            }
        }
        long percent = itemParamRaw(27);
        if (p.skill_point[9] > 0) {
            for (Option op : p.skills[9].mLvSkill[p.skill_point[9] - 1].minfo) {
                if (op.id == 27) {
                    percent += op.getParam(0);
                    break;
                }
            }
        }
        percent = core.CharacterStatLimits.option(27,percent);
        hpm += ((hpm * (percent / 100)) / 100);
        EffTemplate ef = p.get_EffDefault(2);
        if (ef != null) {
            hpm = (hpm * 8) / 10;
        }
        if (hpm > 2_000_000_000) {
            hpm = 2_000_000_000;
        }
        if (get_EffDefault(StrucEff.NOI_TAI_BANG) != null) {
            hpm = hpm / 5 * 4;

        }
        return core.CharacterStatLimits.cap("hp_max",(long)(hpm * Manager.ratio_hp));
    }

    @Override
    public int get_MpMax() {
        long mpm = 250;
        switch (p.clazz) {
            case 0:
            case 1: {
                mpm += get_point(4) * 10L;
                break;
            }
            case 2: {
                mpm += 10 + get_point(3) + get_point(4) * 11L;
                break;
            }
            case 3: {
                mpm += 5 + get_point(3) + get_point(4) * 11L;
                break;
            }
        }
        long percent = itemParamRaw(28);
        if (p.skill_point[10] > 0) {
            for (Option op : p.skills[10].mLvSkill[p.skill_point[10] - 1].minfo) {
                if (op.id == 28) {
                    percent += op.getParam(0);
                    break;
                }
            }
        }
        percent = core.CharacterStatLimits.option(28,percent);
        mpm += ((mpm * (percent / 100)) / 100);
        EffTemplate ef = p.get_EffDefault(2);
        if (ef != null) {
            mpm = (mpm * 8) / 10;
        }
        if (mpm > 2_000_000_000) {
            mpm = 2_000_000_000;
        }
        return core.CharacterStatLimits.cap("mp_max",mpm);
    }

    private int skillParamRaw(int id) {
        long param = 0;
        for (int i = 0; i < p.skill_point.length; i++) {
            if (p.skill_point[i] > 0) {
                Option[] temp = p.skills[i].mLvSkill[get_skill_point(i) - 1].minfo;
                for (Option op : temp) {
                    if (op.id == (byte) id) {
                        param += op.getParam(0);
                    }
                }
            }
        }
        return (int)Math.max(0,Math.min(2_000_000_000L,param));
    }

    @Override
    public int get_Pierce() {
        long pie = (long) itemParamRaw(36) + skillParamRaw(36);
        pie += get_point(4) * 2L;
        EffTemplate ef = get_EffDefault(36);
        if (ef != null) {
            pie += ef.param;
        }
        EffTemplate eff_ve_binh = getEffTinhTu(EffTemplate.GIAP_VE_BINH);
        if (eff_ve_binh != null) {
            pie = pie / 10;
        }
        return core.CharacterStatLimits.option(36,(long)(pie / 2.1));
    }

    @Override
    public int get_PhanDame() {
        long param = 2L * get_point(3);
        param += itemParamRaw(35);
        EffTemplate ef = get_EffDefault(35);
        if (ef != null) {
            param += ef.param;
        }
        EffTemplate eff_thien_su = getEffTinhTu(EffTemplate.GIAP_THIEN_SU);
        if (eff_thien_su != null) {
            param = param / 10;
        }
        return core.CharacterStatLimits.option(35,(long)(param / 2.1));
    }

    @Override
    public int get_Miss(boolean giam_ne) {
        long param = 2L * get_point(2);
        param += itemParamRaw(34);
        EffTemplate ef = get_EffDefault(34);
        if (ef != null) {
            param += ef.param;
        }
        if (giam_ne) {
            param = param / 10 * 9;
        }
        return core.CharacterStatLimits.option(34,(long)(param / 1.8));
    }

    @Override
    public int get_Crit() {
        long crit = (long) itemParamRaw(33) + skillParamRaw(33);
        crit += get_point(1) * 2L;
        EffTemplate ef = get_EffDefault(33);
        if (ef != null) {
            crit += ef.param;
        }
        EffTemplate eff_bach_kim = getEffTinhTu(EffTemplate.GIAP_BACH_KIM);
        if (eff_bach_kim != null) {
            crit = crit / 10;
        }
        return core.CharacterStatLimits.option(33,(long)(crit / 2.1));
    }

    public int get_skill_point(int i) {
        if (p.skill_point[i] > 0) {
            int par_ = p.skill_point[i] + get_skill_point_plus(i);
            return (par_ > 15 ? 15 : par_);
        }
        return 0;
    }

    @Override
    public int get_PercentDefBase() {
        long def = itemParamRaw(15);
        def += get_point(2) * 10L;
        if (get_skill_point(15) > 0) {
            for (Option op : p.skills[15].mLvSkill[get_skill_point(15) - 1].minfo) {
                if (op.id == 15) {
                    def += op.getParam(0);
                    break;
                }
            }
        }
        EffTemplate ef = p.get_EffDefault(24);
        if (ef != null) {
            def += ef.param;
        }
        EffTemplate temp2 = p.get_EffDefault(StrucEff.PowerWing);
        if (temp2 != null) {
            def += 3000;
        }
        if (p.get_EffDefault(StrucEff.NOI_TAI_LUA) != null) {
            def -= 2000;
        }
        if (def < 0) {
            def = 0;
        }
        return core.CharacterStatLimits.option(15,def);
    }

    @Override
    public int get_DefBase() {
        long def = itemParamRaw(14);
        switch (p.clazz) {
            case 0, 2: {
                def += get_point(2) * 20L;
                break;
            }
            case 1, 3: {
                def += get_point(2) * 22L;
                break;
            }
        }
        def += ((def * (get_PercentDefBase() / 100)) / 100);
        EffTemplate ef = p.get_EffDefault(0);
        if (ef != null) {
            def = (def * 8) / 10;
        }
        ef = p.get_EffDefault(15);
        if (ef != null) {
            def += (def * (ef.param / 100)) / 100;
        }
        return core.CharacterStatLimits.option(14,(long)(def * 0.8));
    }

    @Override
    public int get_PercentDameProp(int type) {
        if(type==7)type=0;
        if (type == 0) {
            long percent = itemParamRaw(7);
            switch (p.clazz) {
                case 0:
                case 1: {
                    percent += get_point(1) * 20L;
                    break;
                }
                case 2:
                case 3: {
                    percent += get_point(1) * 20L + get_point(4) * 18L;
                    break;
                }
            }
            if (get_skill_point(11) > 0) {
                for (Option op : p.skills[11].mLvSkill[get_skill_point(11) - 1].minfo) {
                    if (op.id == 7) {
                        percent += op.getParam(0);
                        break;
                    }
                }
            }
            EffTemplate eff = get_EffDefault(StrucEff.BuffSTVL);
            if (eff != null) {
                percent += eff.param;
            }
            if (p.getEffTinhTu(EffTemplate.SPECIAL) != null) {
                percent += 4000;
            }
            EffTemplate temp2 = p.get_EffDefault(StrucEff.PowerWing);
            if (temp2 != null) {
                percent += 3000;
            }
            return core.CharacterStatLimits.option(7,percent);
        }
        long perct = 0;
        switch (p.clazz) {
            case 0: {
                if (type == 9 || type == 2) {
                    perct += get_point(1) * 20L;
                    perct += itemParamRaw(9);
                    if (get_skill_point(12) > 0) {
                        for (Option op : p.skills[12].mLvSkill[get_skill_point(12) - 1].minfo) {
                            if (op.id == 9) {
                                perct += op.getParam(0);
                                break;
                            }
                        }
                    }
                }
                EffTemplate eff = get_EffDefault(StrucEff.BuffSTLua);
                if (eff != null) {
                    perct += eff.param;
                }
                break;
            }
            case 1: {
                if (type == 11 || type == 4) {
                    perct += get_point(1) * 20L;
                    perct += itemParamRaw(11);
                    if (get_skill_point(12) > 0) {
                        for (Option op : p.skills[12].mLvSkill[get_skill_point(12) - 1].minfo) {
                            if (op.id == 11) {
                                perct += op.getParam(0);
                                break;
                            }
                        }
                    }
                }
                EffTemplate eff = get_EffDefault(StrucEff.BuffSTDoc);
                if (eff != null) {
                    perct += eff.param;
                }
                break;
            }
            case 2: {
                if (type == 8 || type == 1) {
                    perct += get_point(1) * 20L + get_point(4) * 18L;
                    perct += itemParamRaw(8);
                    if (get_skill_point(12) > 0) {
                        for (Option op : p.skills[12].mLvSkill[get_skill_point(12) - 1].minfo) {
                            if (op.id == 8) {
                                perct += op.getParam(0);
                                break;
                            }
                        }
                    }
                }
                EffTemplate eff = get_EffDefault(StrucEff.BuffSTBang);
                if (eff != null) {
                    perct += eff.param;
                }
                break;
            }
            case 3: {
                if (type == 10 || type == 3) {
                    perct += get_point(1) * 20L + get_point(4) * 18L;
                    perct += itemParamRaw(10);
                    if (get_skill_point(12) > 0) {
                        for (Option op : p.skills[12].mLvSkill[get_skill_point(12) - 1].minfo) {
                            if (op.id == 10) {
                                perct += op.getParam(0);
                                break;
                            }
                        }
                    }
                }
                EffTemplate eff = get_EffDefault(StrucEff.BuffSTDien);
                if (eff != null) {
                    perct += eff.param;
                }
                break;
            }
        }
        if (p.getEffTinhTu(EffTemplate.SPECIAL) != null) {
            perct += 4000;
        }
        EffTemplate temp2 = p.get_EffDefault(StrucEff.PowerWing);
        if (temp2 != null) {
            perct += 3000;
        }
        return core.CharacterStatLimits.option(type>=7?type:type+7,perct);
    }

    @Override
    public int get_DameBase() {
        return core.CharacterStatLimits.option(40,get_param_view_in4(40));
    }

    @Override
    public int get_DameProp(int type) {
        if (type == 0) {
            long dame = itemParamRaw(0);
            switch (p.clazz) {
                case 0, 1: {
                    dame += get_point(1) * 4;
                    break;
                }
                case 2, 3: {
                    dame += get_point(4) * 4;
                    break;
                }
            }
            dame += ((dame * (get_PercentDameProp(0) / 100)) / 100);
            if (dame > 2_000_000_000) {
                dame = 2_000_000_000;
            }
            return core.CharacterStatLimits.option(0,dame);
        }
        long dprop = 0;
        switch (p.clazz) {
            case 0: {
                if (type == 2) {
                    dprop += get_point(1) * 4L;
                    dprop += itemParamRaw(2);
                }
                break;
            }
            case 1: {
                if (type == 4) {
                    dprop += get_point(1) * 4L;
                    dprop += itemParamRaw(4);
                }
                break;
            }
            case 2: {
                if (type == 1) {
                    dprop += get_point(4) * 4L;
                    dprop += itemParamRaw(1);
                }
                break;
            }
            case 3: {
                if (type == 3) {
                    dprop += get_point(4) * 4L;
                    dprop += itemParamRaw(3);
                }
                break;
            }
        }
        dprop += ((dprop * (get_PercentDameProp(type) / 100)) / 100);
        if (dprop > 2_000_000_000) {
            dprop = 2_000_000_000;
        }
        return core.CharacterStatLimits.option(type,dprop);
    }

    public int get_skill_point_plus(int i) {
        int par = 0;
        if (i >= 1 && i <= 8 || i == 19 || i == 20 || i == 17) {
            par = itemParamRaw(37);
        }
        if ((i >= 9 && i <= 16) || i == 18) {
            par = itemParamRaw(38);
        }
        return (par > 5) ? 5 : par;
    }

    @Override
    public int get_PercentDefProp(int type) {
        long param = (long) itemParamRaw(type) + skillParamRaw(type);
        EffTemplate ef = p.get_EffDefault(4);
        if (ef != null) {
            param -= 1000;
        }
        if (param < 0) {
            param = 0;
        }
        if (p.getEffTinhTu(EffTemplate.SPECIAL) != null) {
            param += 4000;
        }
        if (p.get_EffDefault(StrucEff.NOI_TAI_VAT_LY) != null) {
            param -= 1000;
        }
        if (param < 0) {
            param = 0;
        }
        return core.CharacterStatLimits.option(type,param);
    }

    @Override
    public void SetDie(Map map, MainObject mainAtk) throws IOException {
        if (map.map_id == 87) {
            ChiemThanhManager.PlayerDie(p);
        }
        if (map.map_id == 102 && map.kingCupMap != null && map.kingCupMap.timeWait < System.currentTimeMillis()) {
            Player p0 = (Player) mainAtk;
            map.kingCupMap.end_round();
            p0.countWin++;
            map.kingCupMap.send_notify(String.format("%s đã chiến thắng %s trong hiệp thi đấu thứ %s", mainAtk.name, p.name, map.kingCupMap.countMatch));
        }
        p.time_die = System.currentTimeMillis();
        p.dame_affect_special_sk = 0;
        p.hp = 0;
        p.isDie = true;
        if (p.type_use_mount < 6 && p.type_use_mount > 10) {
            p.type_use_mount = -1;
            map.send_mount(p);
        }
        Player pATK = mainAtk.isPlayer() ? (Player) mainAtk : null;
        if (p.isLiveSquire) {
            Squire.squireLeaveMap(p);
            p.isLiveSquire = false;
        }
        if (map.isMapLangPhuSuong()) {
            if (pATK!= null && pATK.isPlayer()) {
                pATK.langPhuSuong();
            }
            p.langPhuSuong();
        }
        if (pATK != null) {
            if (pATK.list_enemies.contains(this.name)) {
                pATK.list_enemies.remove(this.name);
                MapService.SendChat(map, pATK, "Này Thì Cắn :v", true);
            } else if (p.typepk == -1) {
                if (!p.list_enemies.contains(pATK.name)) {
                    p.list_enemies.add(pATK.name);
                    if (p.list_enemies.size() > 20) {
                        p.list_enemies.remove(0);
                    }
                }
                MapService.SendChat(map, p, "Thằng ranh con này tí bố online bố sút cho không trượt phát nào ><", true);
            }
            if (pATK.total_item_param(116) > Util.nextInt(10000)) {
                p.veLang();
                Service.send_notice_nobox_white(pATK.conn, "Bạn đã đánh đối thủ đăng xuất");
            }
        }
    }

    public boolean mienST(byte type_dame) {
        return this.itemParamRaw(-123 + type_dame) > Util.random(10000);
    }

    public boolean isEffTinhTu(int id) {
        return this.itemParamRaw(id) > Util.random(10000);
    }

    @Override
    public int get_TypeObj() {
        return 0;
    }

    @Override
    public void update(Map map) {
        try {
            if(core.CharacterStatLimits.normalize(p))Service.send_char_main_in4(p);
            if (isDie) {
                return;
            }
            //<editor-fold defaultstate="collapsed" desc="auto +hp,mp       ..."> 
            EffTemplate vet_thuong_sau = p.get_EffDefault(StrucEff.VET_THUONG_SAU);
            EffTemplate te_cong = p.get_EffDefault(StrucEff.TE_CONG);
            int percent = core.CharacterStatLimits.combined(p,29);
            if (p.time_buff_hp < System.currentTimeMillis() && vet_thuong_sau == null && te_cong == null) {
                p.time_buff_hp = System.currentTimeMillis() + 5000L;
                if (percent > 0 && p.hp < p.body.get_HpMax()) {
                    long param = (((long) p.body.get_HpMax()) * (percent / 100)) / 100;
                    Service.usepotion(p, 0, param);
                }
            }
            EffTemplate eff_tan_phe = p.getEffTinhTu(EffTemplate.TAN_PHE);
            percent = core.CharacterStatLimits.combined(p,30);
            if (p.time_buff_mp < System.currentTimeMillis() && eff_tan_phe == null) {
                p.time_buff_mp = System.currentTimeMillis() + 5000L;
                if (percent > 0 && p.mp < p.body.get_MpMax()) {
                    long param = (((long) p.body.get_MpMax()) * (percent / 100)) / 100;
                    Service.usepotion(p, 1, param);
                }
            }

			int mountMpPercent = core.MountStatsConfig.bonus(p,"mp_regen_bp");
			long now = System.currentTimeMillis();
			if (mountMpPercent <= 0) {
				p.time_buff_mount_mp = 0;
			} else if (p.time_buff_mount_mp == 0) {
				p.time_buff_mount_mp = now + core.MountStatsConfig.bonus(p,"mp_interval_ms");
			} else if (p.time_buff_mount_mp <= now) {
				p.time_buff_mount_mp = now + core.MountStatsConfig.bonus(p,"mp_interval_ms");
				if (eff_tan_phe == null && p.mp < p.body.get_MpMax()) {
					long amount = (long) p.body.get_MpMax() * mountMpPercent / 10000L;
					Service.usepotion(p, 1, amount);
				}
			}
            //</editor-fold>    auto +hp,mp

            //<editor-fold defaultstate="collapsed" desc="eff Player       ...">  
            long _time = System.currentTimeMillis();
            if (get_EffMe_Kham(StrucEff.BongLua) != null && !p.isDie) {
                Service.usepotion(p, 0, (int) -(p.hp * Util.random(5, 10) * 0.01));
//                p.hp -= (int) (p.hp * Util.random(5, 10) * 0.01);
                if (p.hp <= 0) {
                    p.hp = 1;
                }
//                Service.send_char_main_in4(p);
            }
            if (get_EffMe_Kham(StrucEff.BongLanh) != null) {
                Service.usepotion(p, 1, (int) -(p.mp * Util.random(5, 10) * 0.01));
//                p.mp -= (int) (p.mp * Util.random(5, 10) * 0.01);
//                Service.send_char_main_in4(p);
            }
            if (getEffTinhTu(EffTemplate.THIEU_CHAY) != null) {
                Service.usepotion(p, 0, -1500);
                if (p.hp <= 0) {
                    p.hp = 1;
                }
            }
            EffTemplate eff = get_EffDefault(StrucEff.NOI_TAI_DOC);
            if (eff != null) {
                Service.usepotion(p, 0, -eff.param);
            }
            if (p.hp <= 0 && !p.isDie) {
                p.hp = 0;
                p.isDie = true;
            }
            //</editor-fold>    eff Player

            if (p.pet_di_buon != null && p.pet_di_buon.id_map == p.map.map_id && p.map.zone_id == p.map.maxzone
                    && !p.pet_di_buon.item.isEmpty() && map.time_add_bot < System.currentTimeMillis()) {
                Bot bot = new Bot(map.baseID--, p);
                bot.target = p;
                for (int i = 0; i < map.players.size(); i++) {
                    if (map.players.get(i) != null) {
                        bot.send_info(map.players.get(i));
                    }
                }
                map.time_add_bot = System.currentTimeMillis() + 15000L;
                map.bots.add(bot);
            }
            if (map.zone_id == 1 && !Map.is_map_not_zone2(map.map_id) && !p.isSquire) {
                EffTemplate ef = get_EffDefault(-127);
                if (ef == null) {
                   Map m = Map.get_map_by_id(map.map_id)[0];
                   MapService.leave(m, p);
                   p.map = m;
                   MapService.enter(p.map, p);
                }
            }
            if (map.isMapLangPhuSuong() && !p.isSquire) {
                EffTemplate ef = get_EffDefault(-128);
                if (ef == null) {
                    p.langPhuSuong();
                }
            }
        } catch (Exception e) {
            e.printStackTrace();
        }
    }

}
