package event_daily;

import java.util.Calendar;
import java.util.HashSet;
import java.util.Set;

/** Runtime configuration for the battlefield event. */
public final class ChienTruongConfig {

    private static volatile String days = "1,2,3,4,5,6,7";
    private static volatile int registerHour = 20;
    private static volatile int registerMinute = 45;
    private static volatile int startHour = 21;
    private static volatile int startMinute = 30;
    private static volatile int battleMinutes = 45;
    private static volatile int housesPerFaction = 7;
    private static volatile boolean respawnHouses;

    private ChienTruongConfig() {
    }

    public static synchronized void apply(String newDays, int newRegisterHour, int newRegisterMinute,
            int newStartHour, int newStartMinute, int newBattleMinutes, int newHousesPerFaction,
            boolean newRespawnHouses) {
        validate(newDays, newRegisterHour, newRegisterMinute, newStartHour, newStartMinute,
                newBattleMinutes, newHousesPerFaction);
        days = normalizeDays(newDays);
        registerHour = newRegisterHour;
        registerMinute = newRegisterMinute;
        startHour = newStartHour;
        startMinute = newStartMinute;
        battleMinutes = newBattleMinutes;
        housesPerFaction = newHousesPerFaction;
        respawnHouses = newRespawnHouses;
    }

    private static void validate(String selectedDays, int openHour, int openMinute,
            int beginHour, int beginMinute, int duration, int houses) {
        String normalizedDays = normalizeDays(selectedDays);
        if (normalizedDays.isEmpty()) {
            throw new IllegalArgumentException("Phải chọn ít nhất một ngày diễn ra chiến trường.");
        }
        if (openHour < 0 || openHour > 23 || beginHour < 0 || beginHour > 23
                || openMinute < 0 || openMinute > 59 || beginMinute < 0 || beginMinute > 59) {
            throw new IllegalArgumentException("Giờ chiến trường không hợp lệ.");
        }
        int openTime = openHour * 60 + openMinute;
        int beginTime = beginHour * 60 + beginMinute;
        if (beginTime <= openTime) {
            throw new IllegalArgumentException("Giờ bắt đầu phải sau giờ mở đăng ký trong cùng ngày.");
        }
        if (duration < 1 || duration > 1440) {
            throw new IllegalArgumentException("Thời gian chiến đấu phải từ 1 đến 1440 phút.");
        }
        if (houses < 1 || houses > 15) {
            throw new IllegalArgumentException("Số nhà chính mỗi phe phải từ 1 đến 15.");
        }
    }

    private static String normalizeDays(String value) {
        Set<Integer> selected = new HashSet<>();
        if (value != null) {
            for (String part : value.split(",")) {
                try {
                    int day = Integer.parseInt(part.trim());
                    if (day >= Calendar.SUNDAY && day <= Calendar.SATURDAY) {
                        selected.add(day);
                    }
                } catch (NumberFormatException ignored) {
                }
            }
        }
        StringBuilder result = new StringBuilder();
        for (int day = Calendar.SUNDAY; day <= Calendar.SATURDAY; day++) {
            if (selected.contains(day)) {
                if (result.length() > 0) {
                    result.append(',');
                }
                result.append(day);
            }
        }
        return result.toString();
    }

    public static boolean isScheduledDay(int calendarDay) {
        for (String value : days.split(",")) {
            if (!value.isEmpty() && Integer.parseInt(value) == calendarDay) {
                return true;
            }
        }
        return false;
    }

    public static int getRegisterMinuteOfDay() {
        return registerHour * 60 + registerMinute;
    }

    public static int getStartMinuteOfDay() {
        return startHour * 60 + startMinute;
    }

    public static int getRegistrationSeconds() {
        return (getStartMinuteOfDay() - getRegisterMinuteOfDay()) * 60;
    }

    public static String formatRegisterTime() {
        return String.format("%02d:%02d", registerHour, registerMinute);
    }

    public static String formatStartTime() {
        return String.format("%02d:%02d", startHour, startMinute);
    }

    public static String getDaysDisplay() {
        if ("1,2,3,4,5,6,7".equals(days)) {
            return "hằng ngày";
        }
        String[] names = {"", "Chủ Nhật", "Thứ Hai", "Thứ Ba", "Thứ Tư", "Thứ Năm", "Thứ Sáu", "Thứ Bảy"};
        StringBuilder result = new StringBuilder();
        for (String value : days.split(",")) {
            if (value.isEmpty()) {
                continue;
            }
            if (result.length() > 0) {
                result.append(", ");
            }
            result.append(names[Integer.parseInt(value)]);
        }
        return result.toString();
    }

    public static String getDays() { return days; }
    public static int getRegisterHour() { return registerHour; }
    public static int getRegisterMinute() { return registerMinute; }
    public static int getStartHour() { return startHour; }
    public static int getStartMinute() { return startMinute; }
    public static int getBattleMinutes() { return battleMinutes; }
    public static int getHousesPerFaction() { return housesPerFaction; }
    public static boolean isRespawnHouses() { return respawnHouses; }
}
