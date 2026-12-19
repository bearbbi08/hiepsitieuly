package core;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.sql.*;
import java.util.ArrayList;
import java.util.HexFormat;

/** Account-row locking is shared with the PHP wallet. No cached balance is persisted. */
public final class CoinWallet {
    public static final long MAX = 2_000_000_000_000_000L;
    public static final long GM_DEFAULT = 10_000_000_000L;
    private CoinWallet() { }

    public static void prepare() throws SQLException {
        try (Connection c=SQL.gI().getConnection(); Statement s=c.createStatement()) {
            try (ResultSet rs=s.executeQuery("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('account','web_audit','web_coin_defaults','web_coin_transactions')")) {
                int count=0;
                while(rs.next()) { count++; if (!"InnoDB".equalsIgnoreCase(rs.getString(2))) throw new SQLException("Coin tables must use InnoDB"); }
                if(count!=4) throw new SQLException("Thiếu bảng Coin. Kiểm tra cấu trúc database theo hso_spk.sql trước khi khởi động.");
            }
            try (ResultSet rs=s.executeQuery("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='account' AND COLUMN_NAME IN ('coin','coin_old')) OR (TABLE_NAME='history_coin' AND COLUMN_NAME='coin_change'))")) {
                int count=0;
                while(rs.next()) { count++; if(!"bigint".equals(rs.getString(1))) throw new SQLException("Coin cần BIGINT. Kiểm tra kiểu cột theo hso_spk.sql rồi khởi động lại."); }
                if(count!=3) throw new SQLException("Coin columns missing");
            }
            s.executeQuery("SELECT account_id,account_user,created_at FROM web_coin_defaults LIMIT 0").close();
            s.executeQuery("SELECT request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at FROM web_coin_transactions LIMIT 0").close();
            ArrayList<Integer> ids=new ArrayList<>();
            try(ResultSet rs=s.executeQuery("SELECT id FROM account WHERE ac_admin>0 ORDER BY id")) { while(rs.next()) ids.add(rs.getInt(1)); }
            c.rollback();
            for(int id:ids) balance(id);
        }
    }

    public static long balance(int accountId) throws SQLException { return transact(accountId,0,false); }
    public static long change(int accountId,long delta) throws SQLException { return transact(accountId,delta,true); }
    static long creditQuest(Connection c,int id,long amount,String request,String title)throws SQLException{
        long balance=creditGift(c,id,amount,request,title);
        if(amount>0)try(PreparedStatement q=c.prepareStatement("UPDATE web_coin_transactions SET actor='game:npc_quest',operation='npc_quest',reason=? WHERE request_id=?")){q.setString(1,"Thưởng nhiệm vụ NPC: "+title);q.setString(2,request);if(q.executeUpdate()!=1)throw new SQLException("Quest wallet ledger missing");}return balance;
    }


    /** VIP quota and payment share one SQL transaction owned by MapVipAccess. */
    static long debitMapVip(Connection c,int id,long cost,String request,int mapId)throws SQLException {
        if(cost!=0&&cost!=20_000)throw new SQLException("Invalid VIP price");
        String user;long before;
        try(PreparedStatement s=c.prepareStatement("SELECT user,coin FROM account WHERE id=? FOR UPDATE")){s.setInt(1,id);try(ResultSet r=s.executeQuery()){if(!r.next())throw new SQLException("Account missing");user=r.getString(1);before=r.getLong(2);}}
        check(before);if(before<cost)throw new IllegalArgumentException("Không đủ 20.000 Coin để mua vé VIP.");long after=before-cost;
        if(cost==0)return after;
        try(PreparedStatement s=c.prepareStatement("UPDATE account SET coin=? WHERE id=?")){s.setLong(1,after);s.setInt(2,id);s.executeUpdate();}
        try(PreparedStatement s=c.prepareStatement("INSERT INTO web_coin_transactions (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at) VALUES (?,?,?,?,'game:map_vip','vip_entry',?,?,?,?,?,NOW())")){
            s.setString(1,request);try{s.setString(2,HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(request.getBytes(StandardCharsets.UTF_8))));}catch(Exception e){throw new SQLException(e);}s.setInt(3,id);s.setString(4,user);s.setLong(5,cost);s.setLong(6,-cost);s.setLong(7,before);s.setLong(8,after);s.setString(9,"Vé VIP 2 giờ, map "+mapId);s.executeUpdate();
        }
        return after;
    }

    /** Caller owns the gift transaction; never commits a partial reward. */
    static long creditGift(Connection c,int id,long amount,String request,String code) throws SQLException {
        check(amount);
        String user; long before; boolean gm;
        try(PreparedStatement s=c.prepareStatement("SELECT user,coin,ac_admin FROM account WHERE id=? FOR UPDATE")) {
            s.setInt(1,id);
            try(ResultSet rs=s.executeQuery()) {
                if(!rs.next()) throw new SQLException("Account not found");
                user=rs.getString(1); before=rs.getLong(2); gm=rs.getInt(3)>0;
            }
        }
        check(before); if(gm) before=seed(c,id,user,before);
        long after=Math.addExact(before,amount);
        GiftEquipment.require(after<=MAX,"Ví Coin đã gần đầy. Hãy giảm số dư trước khi nhận giftcode.");
        if(amount==0) return after;
        try(PreparedStatement s=c.prepareStatement("UPDATE account SET coin=? WHERE id=?")) { s.setLong(1,after);s.setInt(2,id);s.executeUpdate(); }
        String fingerprint;
        try { fingerprint=HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest((request+":"+amount).getBytes(StandardCharsets.UTF_8))); }
        catch(java.security.NoSuchAlgorithmException e) { throw new SQLException(e); }
        try(PreparedStatement s=c.prepareStatement("INSERT INTO web_coin_transactions (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at) VALUES (?,?,?,?,'game:giftcode','giftcode',?,?,?,?,?,NOW())")) {
            s.setString(1,request);s.setString(2,fingerprint);s.setInt(3,id);s.setString(4,user);s.setLong(5,amount);s.setLong(6,amount);s.setLong(7,before);s.setLong(8,after);s.setString(9,"Nhận giftcode "+code);s.executeUpdate();
        }
        return after;
    }

    private static long transact(int id,long delta,boolean write) throws SQLException {
        if(id<=0) throw new SQLException("Invalid account ID");
        try(Connection c=SQL.gI().getConnection()) {
            try {
                String username; long before; boolean gm;
                try(PreparedStatement s=c.prepareStatement("SELECT user,coin,ac_admin FROM account WHERE id=? FOR UPDATE")) {
                    s.setInt(1,id);
                    try(ResultSet rs=s.executeQuery()) {
                        if(!rs.next()) throw new SQLException("Account not found");
                        username=rs.getString(1); before=rs.getLong(2); gm=rs.getInt(3)>0;
                    }
                }
                check(before);
                if(gm) before=seed(c,id,username,before);
                long after;
                try { after=write?Math.addExact(before,delta):before; }
                catch(ArithmeticException e) { throw new SQLException("Coin overflow",e); }
                check(after);
                if(write) {
                    try(PreparedStatement s=c.prepareStatement("UPDATE account SET coin=? WHERE id=?")) { s.setLong(1,after); s.setInt(2,id); s.executeUpdate(); }
                }
                c.commit(); return after;
            } catch(SQLException | RuntimeException e) { c.rollback(); throw e; }
        }
    }
    private static void check(long n) throws SQLException { if(n<0 || n>MAX) throw new SQLException("Coin balance out of range","45000"); }

    private static long seed(Connection c,int id,String user,long before) throws SQLException {
        try(PreparedStatement s=c.prepareStatement("SELECT account_user FROM web_coin_defaults WHERE account_id=?")) {
            s.setInt(1,id);
            try(ResultSet rs=s.executeQuery()) {
                if(rs.next()) {
                    if(!user.equals(rs.getString(1))) throw new SQLException("GM ID was renamed or reused; review the default ledger");
                    return before;
                }
            }
        }
        long after=Math.max(before,GM_DEFAULT); String request="gm-default:"+id;
        try(PreparedStatement s=c.prepareStatement("UPDATE account SET coin=? WHERE id=?")) { s.setLong(1,after); s.setInt(2,id); s.executeUpdate(); }
        try(PreparedStatement s=c.prepareStatement("INSERT INTO web_coin_defaults (account_id,account_user,created_at) VALUES (?,?,NOW())")) { s.setInt(1,id); s.setString(2,user); s.executeUpdate(); }
        String fingerprint;
        try { fingerprint=HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(request.getBytes(StandardCharsets.UTF_8))); }
        catch(java.security.NoSuchAlgorithmException e) { throw new SQLException(e); }
        String reason="Cấp mặc định GM một lần; giữ nguyên số dư nếu đã cao hơn 10 tỷ.";
        try(PreparedStatement s=c.prepareStatement("INSERT INTO web_coin_transactions (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at) VALUES (?,?,?,?,'system:gm_default','gm_default',?,?,?,?,?,NOW())")) {
            s.setString(1,request); s.setString(2,fingerprint); s.setInt(3,id); s.setString(4,user);
            s.setLong(5,GM_DEFAULT); s.setLong(6,after-before); s.setLong(7,before); s.setLong(8,after); s.setString(9,reason); s.executeUpdate();
        }
        com.google.gson.JsonObject details=new com.google.gson.JsonObject();
        details.addProperty("request_id",request); details.addProperty("user",user); details.addProperty("before",before); details.addProperty("after",after); details.addProperty("delta",after-before);
        try(PreparedStatement s=c.prepareStatement("INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES ('system:gm_default','coin_gm_default',?,?,'game-server',NOW())")) {
            s.setString(1,Integer.toString(id)); s.setString(2,details.toString()); s.executeUpdate();
        }
        return after;
    }
}
