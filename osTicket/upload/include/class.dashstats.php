<?php
/*
 * DashStats - extra numbers for the staff dashboard, read from what osTicket
 * already records (tickets, thread entries, events, SLA due dates).
 * Customer satisfaction (CSAT) is not recorded by osTicket, so it is not here.
 */
class DashStats {
    // the departments the numbers may cover: the agent's own, as in the classic reports (null only for no limit)
    static $depts = null;

    static function limit($depts) {
        self::$depts = $depts === null ? null : array_values(array_map('intval', (array) $depts));
    }

    // SQL condition on a department column: nothing outside the agent's departments is counted
    static function dept($col) {
        if (self::$depts === null) return '1';
        return self::$depts ? "$col IN (".implode(',', self::$depts).')' : '0';
    }

    static function rows($sql) {
        $out = array();
        if (($res = db_query($sql)))
            while (($r = db_fetch_array($res)))
                $out[] = $r;
        return $out;
    }

    static function one($sql) {
        $r = self::rows($sql);
        return $r ? array_values($r[0])[0] : null;
    }

    // SQL condition for "column falls in the window that ends $off days ago and is $days long"
    static function win($col, $days, $off = 0) {
        $days = (int) $days; $off = (int) $off;
        return "($col >= DATE_SUB(NOW(), INTERVAL ".($days + $off)." DAY) AND $col < DATE_SUB(NOW(), INTERVAL $off DAY))";
    }

    // time until the first staff reply, per ticket
    static function firstReplySql() {
        return "(SELECT th.object_id tid, MIN(e.created) first FROM ".TABLE_PREFIX."thread th
            JOIN ".TABLE_PREFIX."thread_entry e ON e.thread_id=th.id AND e.type='R'
            WHERE th.object_type='T' GROUP BY th.object_id)";
    }

    static function metrics($days, $off = 0) {
        $T = TABLE_PREFIX.'ticket';
        $m = array();
        $m['created'] = (int) self::one("SELECT COUNT(*) FROM $T t WHERE ".self::dept('t.dept_id').' AND '.self::win('t.created', $days, $off));
        $m['closed'] = (int) self::one("SELECT COUNT(*) FROM $T t WHERE ".self::dept('t.dept_id').' AND '.self::win('t.closed', $days, $off));
        $with = (int) self::one("SELECT COUNT(*) FROM $T t WHERE ".self::dept('t.dept_id')." AND t.duedate IS NOT NULL AND ".self::win('t.created', $days, $off));
        $bad = (int) self::one("SELECT COUNT(*) FROM $T t WHERE ".self::dept('t.dept_id')." AND t.duedate IS NOT NULL AND ".self::win('t.created', $days, $off)
            ." AND (t.isoverdue=1 OR (t.closed IS NOT NULL AND t.closed > t.duedate))");
        $m['sla_total'] = $with;
        $m['sla'] = $with ? round(100 * ($with - $bad) / $with, 1) : null;
        $avg = self::one("SELECT AVG(TIMESTAMPDIFF(SECOND, t.created, fr.first)) FROM $T t
            JOIN ".self::firstReplySql()." fr ON fr.tid=t.ticket_id WHERE ".self::dept('t.dept_id').' AND '.self::win('t.created', $days, $off));
        $m['resp'] = $avg === null ? null : (int) $avg;
        $re = (int) self::one("SELECT COUNT(DISTINCT ev.thread_id) FROM ".TABLE_PREFIX."thread_event ev
            JOIN ".TABLE_PREFIX."event e ON e.id=ev.event_id AND e.name='reopened' WHERE ".self::dept('ev.dept_id').' AND '.self::win('ev.timestamp', $days, $off));
        $m['reopen'] = $m['closed'] ? round(100 * min($re, $m['closed']) / $m['closed'], 1) : null;
        return $m;
    }

    static function byStatus() {
        return self::rows("SELECT s.name, s.state, COUNT(*) n FROM ".TABLE_PREFIX."ticket t
            JOIN ".TABLE_PREFIX."ticket_status s ON s.id=t.status_id WHERE ".self::dept('t.dept_id')." GROUP BY s.id, s.name, s.state ORDER BY n DESC");
    }

    // overdue events per weekday, Monday first
    static function breachesByWeekday($days) {
        $out = array_fill(0, 7, 0);
        foreach (self::rows("SELECT WEEKDAY(ev.timestamp) d, COUNT(*) n FROM ".TABLE_PREFIX."thread_event ev
            JOIN ".TABLE_PREFIX."event e ON e.id=ev.event_id AND e.name='overdue'
            WHERE ".self::dept('ev.dept_id').' AND '.self::win('ev.timestamp', $days)." GROUP BY d") as $r)
            $out[(int) $r['d']] = (int) $r['n'];
        return $out;
    }

    static function bySource($days) {
        return self::rows("SELECT source name, COUNT(*) n FROM ".TABLE_PREFIX."ticket t
            WHERE ".self::dept('t.dept_id').' AND '.self::win('t.created', $days)." GROUP BY source ORDER BY n DESC");
    }

    static function agents($days) {
        $T = TABLE_PREFIX.'ticket'; $S = TABLE_PREFIX.'staff';
        return self::rows("SELECT s.staff_id, CONCAT(s.firstname,' ',s.lastname) name,
            (SELECT COUNT(*) FROM $T t JOIN ".TABLE_PREFIX."ticket_status ts ON ts.id=t.status_id
                WHERE t.staff_id=s.staff_id AND ".self::dept('t.dept_id')." AND ts.state='open') open_n,
            (SELECT COUNT(*) FROM $T t WHERE t.staff_id=s.staff_id AND ".self::dept('t.dept_id').' AND '.self::win('t.closed', $days).") closed_n,
            (SELECT COUNT(*) FROM ".TABLE_PREFIX."thread_entry e
                JOIN ".TABLE_PREFIX."thread th ON th.id=e.thread_id AND th.object_type='T'
                JOIN $T t ON t.ticket_id=th.object_id
                WHERE e.staff_id=s.staff_id AND e.type='R' AND ".self::dept('t.dept_id').'
                AND '.self::win('e.created', $days).") replies,
            (SELECT AVG(TIMESTAMPDIFF(SECOND, t.created, fr.first)) FROM $T t
                JOIN ".self::firstReplySql()." fr ON fr.tid=t.ticket_id
                WHERE t.staff_id=s.staff_id AND ".self::dept('t.dept_id').' AND '.self::win('t.created', $days).") resp
            FROM $S s WHERE s.isactive=1 AND ".self::staffIn('s')." ORDER BY closed_n DESC, replies DESC, open_n DESC");
    }

    // only agents who work in the agent's own departments are listed
    static function staffIn($a) {
        if (self::$depts === null) return '1';
        if (!self::$depts) return '0';
        $in = implode(',', self::$depts);
        return "($a.dept_id IN ($in) OR $a.staff_id IN (SELECT x.staff_id FROM ".TABLE_PREFIX."staff_dept_access x WHERE x.dept_id IN ($in)))";
    }

    static function duration($sec) {
        if ($sec === null) return '–';
        $sec = (int) $sec;
        if ($sec < 60) return $sec.'s';
        if ($sec < 3600) return floor($sec / 60).'m '.($sec % 60).'s';
        if ($sec < 86400) return floor($sec / 3600).'h '.floor(($sec % 3600) / 60).'m';
        return floor($sec / 86400).'d '.floor(($sec % 86400) / 3600).'h';
    }
}
