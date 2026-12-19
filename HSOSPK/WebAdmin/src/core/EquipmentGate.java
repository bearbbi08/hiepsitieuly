package core;

import client.Player;
import io.Session;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.locks.ReentrantReadWriteLock;

/** Normal packets remain concurrent; reclamation briefly pauses equipment mutations. */
public final class EquipmentGate {
    public static final ReentrantReadWriteLock LOCK=new ReentrantReadWriteLock(true);
    private EquipmentGate() { }
    public static int version() { return 1; }

    static List<Session> sessions() {
        synchronized (Session.client_entrys) {
            return new ArrayList<>(Session.client_entrys);
        }
    }

    static Player activePlayer(int playerId) {
        Player active = null;
        for (Session session : sessions()) {
            Player player = session == null ? null : session.p;
            // Include a session until its final save completes, including a squire using its owner's bag.
            if (player != null && (player.index == playerId || (!player.isOwner && player.owner != null
                    && player.owner.index == playerId))) {
                if (active != null && active != player) {
                    throw new IllegalArgumentException("Nhân vật có nhiều phiên. Hãy đăng xuất rồi thử lại.");
                }
                active = player;
            }
        }
        return active;
    }

    static boolean editablePlayer(Player player) {
        return player.conn != null && player.conn.connected && player.conn.p == player
                && player.already_setup && player.isOwner && !player.isSquire;
    }
}
