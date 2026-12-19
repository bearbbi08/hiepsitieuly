package event_daily;

import java.io.IOException;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.Collections;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Map.Entry;
import ai.Player_Nhan_Ban;
import client.Player;
import core.Manager;
import core.Service;
import core.Util;
import io.Message;
import map.LeaveItemMap;
import static map.LeaveItemMap.leave_vang;
import map.Map;
import map.MapService;
import map.Mob_in_map;
import map.Vgo;
import template.ItemTemplate3;
import template.MainObject;
import template.Member_ChienTruong;

public class ChienTruong {
    public static int medalDropVersion() { return 1; }
    public static int battleUnitsVersion(){return 1;}
	private static ChienTruong instance;
	private HashMap<String, Member_ChienTruong> list;
	private HashMap<String, Long> houseDamage;
	private List<Member_ChienTruong> BXH;
	private int status; // 0 sleep, 1 : register, 2 : start
	private int time;
	public int[] info_house;
	public List<Player_Nhan_Ban> list_ai;
	public List<Mob_in_map> boss;
        public long vang;	
        public long ngoc;
         

	public int getStatus() {
		return status;
	}

	public int getTime() {
		return time;
	}

	public void setTime(int i) {
		this.time = i;
	}

	public static ChienTruong gI() {
		if (instance == null) {
			instance = new ChienTruong();
			instance.init();
		}
		return instance;
	}

	private void init() {
		this.list = new HashMap<>();
		this.houseDamage = new HashMap<>();
		this.BXH = new ArrayList<>();
		this.status = 0;
		this.time = 0;
		list_ai = Player_Nhan_Ban.init();
		this.boss = new ArrayList<>();
		//
	}

	public synchronized void update() {
		try {
			if (this.status == 1) {
				this.time--;
				if (this.time <= 0) {
					this.start();
				}
			} else if (this.status == 2) {
				this.time--;
				// event
//				if (this.time == 60*58) {
//					create_boss(10);
//				} else
//					if (this.time == 60 * 55) {
//					create_boss(20);
//				}
				//
				if (this.time <= 0) {
					this.finish();
				}
			}
		} catch (IOException e) {
		}
	}

	public synchronized void checkSchedule(Calendar now) throws IOException {
		if (this.status != 0 || !ChienTruongConfig.isScheduledDay(now.get(Calendar.DAY_OF_WEEK))) {
			return;
		}
		int currentMinute = now.get(Calendar.HOUR_OF_DAY) * 60 + now.get(Calendar.MINUTE);
		int registerMinute = ChienTruongConfig.getRegisterMinuteOfDay();
		int startMinute = ChienTruongConfig.getStartMinuteOfDay();
		if (currentMinute >= registerMinute && currentMinute < startMinute) {
			int secondsRemaining = (startMinute - currentMinute) * 60 - now.get(Calendar.SECOND);
			if (openRegisterForSeconds(Math.max(1, secondsRemaining))) {
				Manager.gI().chatKTGprocess("Chiến trường đã mở đăng ký. Hãy đến NPC Mr. Ballard tại Hang Lửa để đăng ký.");
			}
		}
	}

	private void create_boss(int i) {
		if (i == 20) {
			Mob_in_map m = null;
			for (int j = 0; j < boss.size(); j++) {
				if (boss.get(j).is_boss_active) {
					m = boss.get(j);
					break;
				}
			}
			if (m == null) {
				int index = Util.random(boss.size());
				if (!boss.get(index).is_boss_active && boss.get(index).level == 10) {
					boss.get(index).level = 100;
					boss.get(index).is_boss_active = true;
				}
				try {
					Manager.gI().chatKTGprocess(" Xà nữ xuất hiện tại chiến trường.");
				} catch (IOException e) {
					e.printStackTrace();
				}
			} else {
				for (int j = 0; j < boss.size(); j++) {
					if (!boss.get(j).equals(m) && boss.get(j).zone_id == m.zone_id) {
						boss.get(j).level = 100;
						boss.get(j).is_boss_active = true;
						break;
					}
				}
				try {
					Manager.gI().chatKTGprocess(" Xà nữ xuất hiện tại chiến trường.");
				} catch (IOException e) {
					e.printStackTrace();
				}
			}
		} else {
			int index = Util.random(boss.size());
			if (!boss.get(index).is_boss_active && boss.get(index).level == 10) {
				boss.get(index).level = 50;
				boss.get(index).is_boss_active = true;
			}
			try {
				Manager.gI().chatKTGprocess(" Xà nữ xuất hiện tại chiến trường.");
			} catch (IOException e) {
				e.printStackTrace();
			}
		}
	}

	private void start() throws IOException {
		if (this.status == 1) {
			Manager.gI().chatKTGprocess("Chiến trường bắt đầu , hãy kiếm thật nhiều nguyên liệu và điểm nào");
			this.BXH.clear();
			this.status = 2;
			this.time = 60 * ChienTruongConfig.getBattleMinutes();
			int configuredHouses = ChienTruongConfig.getHousesPerFaction();
			this.info_house = new int[] {configuredHouses, configuredHouses, configuredHouses, configuredHouses
					// Map.get_map_by_id(56)[0].maxzone, Map.get_map_by_id(60)[0].maxzone,
					// Map.get_map_by_id(58)[0].maxzone, Map.get_map_by_id(54)[0].maxzone
			};
			//
			List<Member_ChienTruong> list = new ArrayList<>();
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				list.add(en.getValue());
			}
			Collections.shuffle(list);
			for (int i = 0; i < list.size(); i++) {
				list.get(i).village = ((i % 4) + 2);
			}
			if (list.size() == 1) {
				list.get(0).village = Util.random(4) + 2;
			}
			// for (int mem : this.info_p) {
			// System.out.print(mem + " ");
			// }
			// System.out.println();
			list.clear();
			//
			byte[] id_map = new byte[] {54, 56, 58, 60, 61};
			int[] activeHouses = new int[4];
			for (int i = 0; i < id_map.length; i++) {
				Map[] mapp = Map.get_map_by_id(id_map[i]);
				for (Map map : mapp) {
					for (Mob_in_map mobb : map.mobs) {
						int factionIndex = getHouseFactionIndex(mobb.template.mob_id);
						if (factionIndex < 0) {
							if (mobb.isBattlefieldFactionGuard()) {
								mobb.Set_hpMax(100_000);
                                mobb.resetBattleLife();core.BattleUnitConfig.apply(mobb);
								mobb.hp = mobb.get_HpMax();
								mobb.ishs = true;
							}
							mobb.isDie = false;
							continue;
						}
						boolean active = activeHouses[factionIndex]++ < configuredHouses;
						mobb.ishs = active;
						mobb.isDie = !active;
						mobb.Set_hpMax(mobb.template.hpmax);
                        mobb.resetBattleLife();core.BattleUnitConfig.apply(mobb);
						mobb.hp = active ? mobb.get_HpMax() : 0;
					}
				}
			}
			for (Player_Nhan_Ban temp : this.list_ai) {
				temp.isdie = false;
				temp.hp = temp.hp_max;
			}
			//
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				// System.out.println(en.getKey() + " " + en.getValue().village);
				Player p0 = Map.get_player_by_name(en.getKey());
				if (p0 != null) {
					Vgo vgo = new Vgo();
					switch (en.getValue().village) {
						case 2: { // lang gio
							vgo.id_map_go = 55;
							vgo.x_new = 224;
							vgo.y_new = 256;
							MapService.change_flag(p0.map, p0, 2);
							break;
						}
						case 3: { // lang lua
							vgo.id_map_go = 59;
							vgo.x_new = 240;
							vgo.y_new = 224;
							MapService.change_flag(p0.map, p0, 1);
							break;
						}
						case 4: { // lang set
							vgo.id_map_go = 57;
							vgo.x_new = 264;
							vgo.y_new = 272;
							MapService.change_flag(p0.map, p0, 4);
							break;
						}
						default: { // 5 lang anh sang
							vgo.id_map_go = 53;
							vgo.x_new = 276;
							vgo.y_new = 246;
							MapService.change_flag(p0.map, p0, 5);
							break;
						}
					}
					p0.change_map(p0, vgo);
				}
			}
		}
	}

	public synchronized void update_house_die(Mob_in_map house) throws IOException {
		if (house == null) {
			return;
		}
		if (ChienTruongConfig.isRespawnHouses()) {
			house.ishs = true;
			house.time_back = System.currentTimeMillis()+core.BattleUnitConfig.houseRespawnDelay(house);
			return;
		}
		house.ishs = false;
		short id = house.template.mob_id;
		switch (id) {
			case 89: { // nha set type 4
				if (this.info_house[2] > 0) {
					this.info_house[2]--;
				}
				break;
			}
			case 90: { // nha gio type 2
				if (this.info_house[0] > 0) {
					this.info_house[0]--;
				}
				break;
			}
			case 91: { // nha anh sang type 5
				if (this.info_house[3] > 0) {
					this.info_house[3]--;
				}
				break;
			}
			case 92: { // nha lua type 3
				if (this.info_house[1] > 0) {
					this.info_house[1]--;
				}
				break;
			}
		}
		for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
			Player p0 = Map.get_player_by_name(en.getKey());
			if (p0 != null) {
				ChienTruong.gI().send_info(p0);
			}
		}
		int dem = 4;
		for (int i = 0; i < info_house.length; i++) {
			if (info_house[i] <= 0) {
				finish_house(i + 2);
				dem--;
			}
		}
		if (dem <= 1) {
			this.time = 5;
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				Player p0 = Map.get_player_by_name(en.getKey());
				if (p0 != null && Map.is_map_chien_truong(p0.map.map_id)) {
					p0.update_point_arena(100);
					ChienTruong.gI().send_info(p0);
					this.update_time(p0);
				}
			}
			// try {
			// this.finish();
			// } catch (IOException e) {
			// e.printStackTrace();
			// }
		}
	}

	private static int getHouseFactionIndex(short mobId) {
		return switch (mobId) {
			case 90 -> 0; // gió
			case 92 -> 1; // lửa
			case 89 -> 2; // sét
			case 91 -> 3; // ánh sáng
			default -> -1;
		};
	}

	private void finish_house(int i) {
		try {
			List<String> list_remove = new ArrayList<>();
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				if (en.getValue().village == i) {
					list_remove.add(en.getKey());
					Player p0 = Map.get_player_by_name(en.getKey());
					if (p0 != null) {
						Vgo vgo = new Vgo();
						vgo.id_map_go = 1;
						vgo.x_new = 432;
						vgo.y_new = 354;
						p0.change_map(p0, vgo);
						MapService.change_flag(p0.map, p0, -1);
					}
				}
			}
			list_remove.forEach(l -> {
				this.list.remove(l);
			});
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				Player p0 = Map.get_player_by_name(en.getKey());
				if (p0 != null && Map.is_map_chien_truong(p0.map.map_id)) {
					ChienTruong.gI().send_info(p0);
				}
			}
		} catch (IOException e) {
			e.printStackTrace();
		}
	}

	private void finish() throws IOException {
		if (this.status == 2) {
			String winningVillage = determineWinningVillage();
			Entry<String, Long> king = getHouseDamageKing();
			Manager.VuaChienTruong = king == null ? "" : king.getKey();
			String kingText = king == null
					? "Không có Vua chiến trường vì chưa có người gây sát thương lên nhà chính."
					: "Vua chiến trường: " + king.getKey() + " với "
							+ Util.number_format(king.getValue()) + " sát thương nhà chính.";
			Manager.gI().chatKTGprocess("Chiến trường kết thúc. Làng chiến thắng: "
					+ winningVillage + ". " + kingText);
			//
//			List<Player> list_receiv = new ArrayList<>();
//			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
//				Player p0 = Map.get_player_by_name(en.getKey());
//				if (p0 != null && Map.is_map_chien_truong(p0.map.map_id)) {
//					list_receiv.add(p0);
//				}
//			}
//			long vang_re = this.vang / (list_receiv.size() < 0 ? 1 : list_receiv.size());
//			long ngoc_re = this.ngoc / (list_receiv.size() < 0 ? 1 : list_receiv.size());
//			list_receiv.forEach(l -> {
//				if (l.conn != null) {
//					l.update_vang(vang_re);
//					l.update_ngoc(ngoc_re);
//					try {
//						l.item.char_inventory(5);
//					} catch (IOException e) {
//						e.printStackTrace();
//					}
//				}
//			});
//			this.vang = 0;
//			this.ngoc = 0;
//			list_receiv.clear();
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				 System.out.println(en.getKey() + " " + en.getValue().village);
				Player p0 = Map.get_player_by_name(en.getKey());
				if (p0 != null) {
					Vgo vgo = new Vgo();
					vgo.id_map_go = 1;
					vgo.x_new = 432;
					vgo.y_new = 354;
					p0.change_map(p0, vgo);
					MapService.change_flag(p0.map, p0, -1);
				}
			}
//			for (int i = 0; i < boss.size(); i++) {
//				boss.get(i).level = 10;
//				boss.get(i).hp = 0;
//				boss.get(i).is_boss_active = false;
//				boss.get(i).isdie = true;
//			}
			for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
				this.BXH.add(en.getValue());
			}
			this.BXH.sort(new Comparator<Member_ChienTruong>() {
				@Override
				public int compare(Member_ChienTruong o1, Member_ChienTruong o2) {
					return o1.point > o2.point ? -1 : 1;
				}
			});
			//
			this.list.clear();
			this.status = 0;
			this.time = 0;
			this.info_house = null;
		}
	}

	public synchronized void register(Player p) throws IOException {
		if (this.list.containsKey(p.name)) {
			Service.send_notice_box(p.conn, "Đã đăng ký rồi");
		} else {
			Member_ChienTruong temp = new Member_ChienTruong();
			temp.name = p.name;
			temp.point = 0;
			temp.village = 0;
			temp.received = false;
			this.list.put(p.name, temp);
			Service.send_notice_box(p.conn, "Đăng ký thành công");
		}
	}

	public synchronized void open_register() throws IOException {
		openRegisterForSeconds(ChienTruongConfig.getRegistrationSeconds());
	}

	public synchronized boolean openRegisterForSeconds(int seconds) {
		if (this.status != 0) {
			return false;
		}
		this.list.clear();
		this.houseDamage.clear();
		Manager.VuaChienTruong = "";
		this.status = 1;
		this.time = Math.max(1, seconds);
		return true;
	}

	public synchronized boolean isOwnHouse(Player player, Mob_in_map house) {
		if (player == null || house == null || !house.isMobCTruongHouse()) {
			return false;
		}
		int factionIndex = getHouseFactionIndex(house.template.mob_id);
		byte[] factionFlags = new byte[] {2, 1, 4, 5};
		return factionIndex >= 0 && player.typepk == factionFlags[factionIndex];
	}

    public synchronized boolean eligibleUnitLoot(Player p,Mob_in_map mob,Map map){
        if(status!=2||p==null||!p.isOwner||p.isSquire||p.map!=map||mob.map_id!=map.map_id||mob.zone_id!=map.zone_id)return false;
        Member_ChienTruong member=list.get(p.name);if(member==null||member.village<2||member.village>5)return false;
        byte[] flags={2,1,4,5};if(p.typepk!=flags[member.village-2])return false;
        return mob.isBattlefieldFactionGuard()?p.typepk!=mob.typepk:mob.isMobCTruongHouse()&&!isOwnHouse(p,mob);
    }

	public synchronized void addHouseDamage(Player player, Mob_in_map house, long damage) {
		if (this.status != 2 || player == null || house == null || damage <= 0
				|| !house.isMobCTruongHouse() || isOwnHouse(player, house)) {
			return;
		}
		this.houseDamage.merge(player.name, damage, Long::sum);
	}

	private Entry<String, Long> getHouseDamageKing() {
		Entry<String, Long> result = null;
		for (Entry<String, Long> entry : this.houseDamage.entrySet()) {
			if (result == null || entry.getValue() > result.getValue()
					|| (entry.getValue().equals(result.getValue())
					&& entry.getKey().compareToIgnoreCase(result.getKey()) < 0)) {
				result = entry;
			}
		}
		return result;
	}

	private String determineWinningVillage() {
		if (this.info_house == null || this.info_house.length < 4) {
			return "Không xác định";
		}
		long[] villagePoints = new long[4];
		for (Member_ChienTruong member : this.list.values()) {
			if (member.village >= 2 && member.village <= 5) {
				villagePoints[member.village - 2] += member.point;
			}
		}
		int maxHouses = 0;
		for (int houses : this.info_house) {
			maxHouses = Math.max(maxHouses, houses);
		}
		long maxPoints = Long.MIN_VALUE;
		for (int i = 0; i < this.info_house.length; i++) {
			if (this.info_house[i] == maxHouses) {
				maxPoints = Math.max(maxPoints, villagePoints[i]);
			}
		}
		String[] names = new String[] {"Gió", "Lửa", "Sét", "Ánh sáng"};
		StringBuilder winners = new StringBuilder();
		for (int i = 0; i < this.info_house.length; i++) {
			if (this.info_house[i] == maxHouses && villagePoints[i] == maxPoints) {
				if (winners.length() > 0) {
					winners.append(", ");
				}
				winners.append(names[i]);
			}
		}
		return winners.length() == 0 ? "Không xác định" : winners.toString();
	}

	public synchronized void startNow() throws IOException {
		if (this.status == 2) {
			throw new IllegalStateException("Chiến trường đang diễn ra.");
		}
		if (this.status == 0) {
			openRegisterForSeconds(1);
		}
		start();
	}

	public synchronized void finishNow() throws IOException {
		if (this.status == 0) {
			throw new IllegalStateException("Chiến trường đang nghỉ.");
		}
		if (this.status == 1) {
			this.list.clear();
			this.status = 0;
			this.time = 0;
		} else if (this.status == 2) {
			finish();
		}
	}

	public void send_info(Player p) throws IOException {
		this.update_time(p);
		for (int i = 2; i < 6; i++) {
			Message m = new Message(-94);
			m.writer().writeByte(i); //
			m.writer().writeByte(this.info_house[i - 2]); // total house
			m.writer().writeShort(total_p_of_house(i)); // total p
			m.writer().writeByte(1);
			p.conn.addmsg(m);
			m.cleanup();
		}
	}

	private int total_p_of_house(int i) {
		int result = 0;
		for (Entry<String, Member_ChienTruong> en : this.list.entrySet()) {
			if (en.getValue().village == i) {
				Player p0 = Map.get_player_by_name(en.getKey());
				if (p0 != null && Map.is_map_chien_truong(p0.map.map_id)) {
					result++;
				}
			}
		}
		return result;
	}

	private void update_time(Player p) throws IOException {
		Message m = new Message(-94);
		m.writer().writeByte(-1); //
		m.writer().writeByte(0);
		m.writer().writeShort(0);
		m.writer().writeByte(0);
		m.writer().writeLong(System.currentTimeMillis() - (60 * 60 - this.time) * 1000L);
		p.conn.addmsg(m);
		m.cleanup();
	}

	public void get_ai(Player p, int id) throws IOException {
		for (int i = 0; i < this.list_ai.size(); i++) {
			Player_Nhan_Ban temp = this.list_ai.get(i);
			if (temp.id == ((short) id)) {
				Message m = new Message(5);
				m.writer().writeShort(temp.id);
				m.writer().writeUTF("Lính canh");
				m.writer().writeShort(temp.x);
				m.writer().writeShort(temp.y);
				m.writer().writeByte(1); // clazz
				m.writer().writeByte(126);
				m.writer().writeByte(1); // head
				m.writer().writeByte(1); // eye
				m.writer().writeByte(Util.random(32,34)); // hair
				m.writer().writeShort(50); // level
				m.writer().writeInt(temp.hp); // hp
				m.writer().writeInt(temp.hp_max); // hp max
				m.writer().writeByte(0); // type
				m.writer().writeShort(0); // point pk
				m.writer().writeByte(3); // size part
				//
				byte[] part_ = new byte[] {8, 0, 1};
				for (int j = 0; j < 3; j++) {
					m.writer().writeByte(part_[j]);
					m.writer().writeByte(0);
					m.writer().writeByte(3);
					m.writer().writeShort(-1);
					m.writer().writeShort(-1);
					m.writer().writeShort(-1);
					m.writer().writeShort(-1); // eff
				}
				//
				m.writer().writeShort(-1); // clan
				m.writer().writeByte(-1); // pet
				m.writer().writeByte(7);
				for (int i1 = 0; i1 < 7; i1++) {
					if (p.conn.version >= 280) {
						m.writer().writeShort(-1);
					} else {
						m.writer().writeByte(-1);
					}
				}
				//
				m.writer().writeShort(-1);
				m.writer().writeByte(-1); // type use mount
				m.writer().writeBoolean(false);
				m.writer().writeByte(1);
				m.writer().writeByte(0);
				m.writer().writeShort(-1); // mat na
				m.writer().writeByte(1); // paint mat na trc sau
				m.writer().writeShort(-1); // phi phong
				m.writer().writeShort(-1); // weapon
				m.writer().writeShort(-1);
				m.writer().writeShort(-1); // hair
				m.writer().writeShort(-1); // wing
				m.writer().writeShort(-1); // body
				m.writer().writeShort(-1); // leg
				m.writer().writeShort(-1); // bienhinh
				p.conn.addmsg(m);
				m.cleanup();
				break;
			}
		}
	}
	public static void Obj_Die(Map map, MainObject mainAtk, MainObject focus)throws IOException{
		if(!mainAtk.isPlayer() || !focus.isMob())return;
		Player p = (Player)mainAtk;
		Mob_in_map mob = (Mob_in_map)focus;
		if (mob != null) {
			if (mob.isBoss() && mob.template.mob_id == 101 && map.map_id == 61) {
				p.update_point_arena(30);
				p.item.char_inventory(5);
			}
            core.BattleUnitConfig.onKill(map,mob,p);
			if (mob.isBattlefieldFactionGuard() && p.typepk != mob.typepk) {
				p.update_point_arena(1);
				p.item.char_inventory(5);

			}
		}
	}
	public Member_ChienTruong get_infor_register(String name) {
		return this.list.get(name);
	}

	public Member_ChienTruong get_bxh(String name) {
		for (int i = 0; i < this.BXH.size(); i++) {
			if (this.BXH.get(i).name.equals(name)) {
				if (i < 10) {
					return this.BXH.get(i);
				}
			}
		}
		return null;
	}

	public int get_index_bxh(Member_ChienTruong temp) {
		return this.BXH.indexOf(temp);
	}
}
