<?php
/*********************************************************************
    class.issue.php

    Issues and system status: known problems affecting shared services,
    with a timeline of public and internal updates (see the Status page).

    Tables are created on first use, so existing installs need no upgrade
    step. All SQL uses db_input() for values.
**********************************************************************/

class Issue {
    const TABLE = 'issue';

    static $stages = array(
        'investigating' => 'Investigating',
        'in_progress'   => 'In Progress',
        'monitoring'    => 'Monitoring',
        'resolved'      => 'Resolved',
    );
    static $severities = array(
        'info'     => 'Informational',
        'minor'    => 'Minor',
        'major'    => 'Major',
        'critical' => 'Critical outage',
    );
    static $states = array(
        'operational' => 'Operational',
        'degraded'    => 'Degraded performance',
        'outage'      => 'Outage',
    );

    static function t($name) { return TABLE_PREFIX . $name; }

    /** Create the tables if they are missing (cheap check, once per request) */
    static function ensureSchema() {
        static $done = false;
        if ($done) return;
        $done = true;
        $res = db_query("SHOW TABLES LIKE ".db_input(self::t('issue')), false);
        if ($res && db_num_rows($res)) {
            // Slice 3 added subscriber confirmation to an existing table
            $c = db_query("SHOW COLUMNS FROM `".self::t('issue_subscriber')."` LIKE 'confirmed'", false);
            if ($c && !db_num_rows($c))
                db_query("ALTER TABLE `".self::t('issue_subscriber')."` ADD `confirmed` tinyint(1) NOT NULL DEFAULT 0 AFTER `token`");
            // Slice 3b: subscribe to individual services
            $c = db_query("SHOW COLUMNS FROM `".self::t('issue_subscriber')."` LIKE 'service_id'", false);
            if ($c && !db_num_rows($c)) {
                db_query("ALTER TABLE `".self::t('issue_subscriber')."` ADD `service_id` int unsigned NOT NULL DEFAULT 0 AFTER `issue_id`");
                db_query("ALTER TABLE `".self::t('issue_subscriber')."` DROP INDEX `sub`, ADD UNIQUE KEY `sub` (`email`,`issue_id`,`service_id`), ADD KEY `token` (`token`)");
            }
            return;
        }
        $q = array();
        $q[] = "CREATE TABLE IF NOT EXISTS `".self::t('service')."` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `name` varchar(120) NOT NULL,
            `description` varchar(255) NOT NULL DEFAULT '',
            `state` varchar(16) NOT NULL DEFAULT 'operational',
            `sort` int NOT NULL DEFAULT 0,
            `updated` datetime NOT NULL,
            PRIMARY KEY (`id`), UNIQUE KEY `name` (`name`)
        ) DEFAULT CHARSET=utf8mb4";
        $q[] = "CREATE TABLE IF NOT EXISTS `".self::t('issue')."` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `title` varchar(200) NOT NULL,
            `description` text,
            `severity` varchar(16) NOT NULL DEFAULT 'minor',
            `stage` varchar(16) NOT NULL DEFAULT 'investigating',
            `staff_id` int unsigned NOT NULL DEFAULT 0,
            `created` datetime NOT NULL,
            `updated` datetime NOT NULL,
            `resolved` datetime DEFAULT NULL,
            PRIMARY KEY (`id`), KEY `stage` (`stage`), KEY `created` (`created`)
        ) DEFAULT CHARSET=utf8mb4";
        $q[] = "CREATE TABLE IF NOT EXISTS `".self::t('issue_update')."` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `issue_id` int unsigned NOT NULL,
            `staff_id` int unsigned NOT NULL DEFAULT 0,
            `body` text NOT NULL,
            `is_public` tinyint(1) NOT NULL DEFAULT 1,
            `stage` varchar(16) DEFAULT NULL,
            `created` datetime NOT NULL,
            PRIMARY KEY (`id`), KEY `issue_id` (`issue_id`)
        ) DEFAULT CHARSET=utf8mb4";
        $q[] = "CREATE TABLE IF NOT EXISTS `".self::t('issue_service')."` (
            `issue_id` int unsigned NOT NULL,
            `service_id` int unsigned NOT NULL,
            PRIMARY KEY (`issue_id`,`service_id`)
        ) DEFAULT CHARSET=utf8mb4";
        $q[] = "CREATE TABLE IF NOT EXISTS `".self::t('issue_subscriber')."` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `email` varchar(255) NOT NULL,
            `issue_id` int unsigned NOT NULL DEFAULT 0,
            `service_id` int unsigned NOT NULL DEFAULT 0,
            `token` char(32) NOT NULL,
            `confirmed` tinyint(1) NOT NULL DEFAULT 0,
            `created` datetime NOT NULL,
            PRIMARY KEY (`id`), UNIQUE KEY `sub` (`email`,`issue_id`,`service_id`), KEY `token` (`token`)
        ) DEFAULT CHARSET=utf8mb4";
        foreach ($q as $sql)
            db_query($sql);
    }

    static function rows($sql) {
        $out = array();
        if ($res = db_query($sql))
            while ($r = db_fetch_array($res))
                $out[] = $r;
        return $out;
    }

    static function row($sql) {
        $r = self::rows($sql);
        return $r ? $r[0] : null;
    }

    /* ---- issues ---- */

    static function listIssues($activeOnly=false, $limit=100) {
        $where = $activeOnly ? "WHERE stage <> 'resolved'" : '';
        return self::rows("SELECT * FROM ".self::t('issue')." $where ORDER BY (stage='resolved'), updated DESC LIMIT ".(int)$limit);
    }

    static function get($id) {
        return self::row("SELECT * FROM ".self::t('issue')." WHERE id=".(int)$id);
    }

    static function create($title, $description, $severity, $staffId, array $serviceIds=array()) {
        if (!isset(self::$severities[$severity])) $severity = 'minor';
        db_query(sprintf("INSERT INTO %s SET title=%s, description=%s, severity=%s, stage='investigating',
            staff_id=%d, created=NOW(), updated=NOW()",
            self::t('issue'), db_input($title), db_input($description), db_input($severity), (int)$staffId));
        $id = db_insert_id();
        foreach ($serviceIds as $sid)
            db_query(sprintf("INSERT IGNORE INTO %s SET issue_id=%d, service_id=%d", self::t('issue_service'), $id, (int)$sid));
        self::notify($id, sprintf(__('New issue: %s'), $title), trim((string) $description));
        return $id;
    }

    static function addUpdate($issueId, $body, $isPublic, $stage, $staffId) {
        if ($stage && !isset(self::$stages[$stage])) $stage = null;
        db_query(sprintf("INSERT INTO %s SET issue_id=%d, staff_id=%d, body=%s, is_public=%d, stage=%s, created=NOW()",
            self::t('issue_update'), (int)$issueId, (int)$staffId, db_input($body), $isPublic ? 1 : 0,
            $stage ? db_input($stage) : 'NULL'));
        $set = "updated=NOW()";
        if ($stage)
            $set .= ", stage=".db_input($stage).", resolved=".($stage == 'resolved' ? 'NOW()' : 'NULL');
        db_query(sprintf("UPDATE %s SET $set WHERE id=%d", self::t('issue'), (int)$issueId));
        if ($isPublic && ($i = self::get($issueId)))
            self::notify($issueId, sprintf('[%s] %s', self::stageLabel($i['stage']), $i['title']), $body);
    }

    static function updates($issueId, $publicOnly=false) {
        return self::rows(sprintf("SELECT * FROM %s WHERE issue_id=%d %s ORDER BY created DESC, id DESC",
            self::t('issue_update'), (int)$issueId, $publicOnly ? 'AND is_public=1' : ''));
    }

    static function issueServices($issueId) {
        return self::rows(sprintf("SELECT s.* FROM %s s JOIN %s x ON x.service_id=s.id WHERE x.issue_id=%d ORDER BY s.sort, s.name",
            self::t('service'), self::t('issue_service'), (int)$issueId));
    }

    /* ---- services ---- */

    static function services() {
        return self::rows("SELECT * FROM ".self::t('service')." ORDER BY sort, name");
    }

    static function addService($name, $description='') {
        db_query(sprintf("INSERT IGNORE INTO %s SET name=%s, description=%s, state='operational', updated=NOW()",
            self::t('service'), db_input($name), db_input($description)));
        return db_insert_id();
    }

    static function setServiceState($id, $state) {
        if (!isset(self::$states[$state])) return;
        db_query(sprintf("UPDATE %s SET state=%s, updated=NOW() WHERE id=%d", self::t('service'), db_input($state), (int)$id));
    }

    static function deleteService($id) {
        db_query(sprintf("DELETE FROM %s WHERE service_id=%d", self::t('issue_service'), (int)$id));
        db_query(sprintf("DELETE FROM %s WHERE id=%d", self::t('service'), (int)$id));
    }

    /** Worst state across services: operational / degraded / outage */
    static function overall() {
        $rank = array('operational'=>0, 'degraded'=>1, 'outage'=>2);
        $worst = 'operational';
        foreach (self::services() as $s)
            if (($rank[$s['state']] ?? 0) > $rank[$worst]) $worst = $s['state'];
        return $worst;
    }

    /* ---- public (customer facing) ---- */

    /** Latest public update of an issue, or null */
    static function latestPublicUpdate($issueId) {
        return self::row(sprintf("SELECT * FROM %s WHERE issue_id=%d AND is_public=1 ORDER BY created DESC, id DESC LIMIT 1",
            self::t('issue_update'), (int)$issueId));
    }

    /** Issues for the public status page: active first, then recently resolved */
    static function publicIssues($resolvedDays=14, $limit=10) {
        $active = self::rows("SELECT * FROM ".self::t('issue')." WHERE stage <> 'resolved' ORDER BY updated DESC");
        $recent = self::rows(sprintf("SELECT * FROM %s WHERE stage = 'resolved' AND resolved >= DATE_SUB(NOW(), INTERVAL %d DAY)
            ORDER BY resolved DESC LIMIT %d", self::t('issue'), (int)$resolvedDays, (int)$limit));
        return array($active, $recent);
    }

    /** Per-day worst severity for the last $days days (for the status bar) */
    static function dailyHealth($days=30) {
        $rank = array('info'=>1, 'minor'=>2, 'major'=>3, 'critical'=>4);
        $out = array();
        for ($i = $days - 1; $i >= 0; $i--)
            $out[date('Y-m-d', strtotime("-$i day"))] = 0;
        $rows = self::rows(sprintf("SELECT severity, DATE(created) d0, DATE(COALESCE(resolved, NOW())) d1 FROM %s
            WHERE COALESCE(resolved, NOW()) >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", self::t('issue'), (int)$days));
        foreach ($rows as $r)
            foreach ($out as $day => $v)
                if ($day >= $r['d0'] && $day <= $r['d1'])
                    $out[$day] = max($out[$day], $rank[$r['severity']] ?? 1);
        return $out;
    }

    /* ---- subscriptions (double opt-in) ---- */

    static function baseUrl() {
        global $cfg;
        return rtrim($cfg->getBaseUrl(), '/');
    }

    /** Always behaves the same to the caller, so addresses cannot be probed */
    static function subscribe($email, $issueId=0, $serviceIds=array()) {
        $email = strtolower(trim($email));
        if (!Validator::is_email($email))
            return false;
        $issueId = (int) $issueId;
        // What to follow: one issue, chosen services, or (nothing chosen) everything
        $targets = array();
        if ($issueId)
            $targets[] = array($issueId, 0);
        else {
            $valid = array();
            foreach (self::services() as $sv) $valid[(int) $sv['id']] = $sv['name'];
            foreach ((array) $serviceIds as $sid)
                if (isset($valid[(int) $sid])) $targets[] = array(0, (int) $sid);
            if (!$targets) $targets[] = array(0, 0);
        }
        $pending = array();
        foreach ($targets as $t) {
            $row = self::row(sprintf("SELECT * FROM %s WHERE email=%s AND issue_id=%d AND service_id=%d",
                self::t('issue_subscriber'), db_input($email), $t[0], $t[1]));
            if ($row && $row['confirmed'])
                continue;
            if ($row && strtotime($row['created']) > time() - 600)
                return true; // a confirmation was just sent
            $pending[] = $t;
        }
        if (!$pending)
            return true;
        $token = bin2hex(random_bytes(16));
        foreach ($pending as $t)
            db_query(sprintf("INSERT INTO %s SET email=%s, issue_id=%d, service_id=%d, token=%s, confirmed=0, created=NOW()
                ON DUPLICATE KEY UPDATE token=VALUES(token), created=NOW()",
                self::t('issue_subscriber'), db_input($email), $t[0], $t[1], db_input($token)));
        $names = array();
        foreach ($pending as $t) {
            if ($t[0] && ($i = self::get($t[0]))) $names[] = $i['title'];
            elseif ($t[1] && isset($valid[$t[1]])) $names[] = $valid[$t[1]];
            else $names[] = __('all system status updates');
        }
        self::mail($email, __('Confirm your status subscription'),
            sprintf(__("Please confirm that you want email updates about: %s\n\nConfirm: %s\n\nIf you did not ask for this you can ignore this message."),
                implode(', ', $names), self::baseUrl().'/status.php?a=confirm&t='.$token));
        return true;
    }

    static function confirm($token) {
        if (!preg_match('/^[0-9a-f]{32}$/', (string) $token)) return false;
        db_query(sprintf("UPDATE %s SET confirmed=1 WHERE token=%s", self::t('issue_subscriber'), db_input($token)));
        return db_affected_rows() > 0 || self::row(sprintf("SELECT id FROM %s WHERE token=%s AND confirmed=1",
            self::t('issue_subscriber'), db_input($token)));
    }

    static function unsubscribe($token) {
        if (!preg_match('/^[0-9a-f]{32}$/', (string) $token)) return false;
        db_query(sprintf("DELETE FROM %s WHERE token=%s", self::t('issue_subscriber'), db_input($token)));
        return db_affected_rows() > 0;
    }

    /** Email every confirmed subscriber of all issues or of this issue */
    static function notify($issueId, $subject, $body) {
        $ids = array(0);
        foreach (self::issueServices($issueId) as $sv) $ids[] = (int) $sv['id'];
        $subs = self::rows(sprintf("SELECT * FROM %s WHERE confirmed=1 AND
            ((issue_id=0 AND service_id=0) OR issue_id=%d OR (service_id <> 0 AND service_id IN (%s)))",
            self::t('issue_subscriber'), (int) $issueId, implode(',', $ids)));
        $sent = array();
        foreach ($subs as $s) {
            if (isset($sent[$s['email']])) continue; // one email per address even if several subscriptions match
            $sent[$s['email']] = true;
            self::mail($s['email'], $subject, sprintf("%s\n\n%s\n\n%s: %s\n%s: %s",
                $body, str_repeat('-', 24),
                __('Details'), self::baseUrl().'/status.php?id='.(int) $issueId,
                __('Unsubscribe'), self::baseUrl().'/status.php?a=unsub&t='.$s['token']));
        }
    }

    static function mail($to, $subject, $body) {
        try {
            require_once INCLUDE_DIR.'class.mailer.php';
            $mailer = new \osTicket\Mail\Mailer();
            return $mailer->send($to, $subject, $body, array('text' => true));
        } catch (Throwable $e) {
            error_log('Issue mail failed: '.$e->getMessage());
            return false;
        }
    }

    /** All issues, newest first, optionally filtered by stage (public history) */
    static function history($stage='') {
        $where = isset(self::$stages[$stage]) ? 'WHERE stage='.db_input($stage) : '';
        return self::rows("SELECT * FROM ".self::t('issue')." $where ORDER BY created DESC LIMIT 500");
    }

    static function stageLabel($k)    { return __(self::$stages[$k] ?? $k); }
    static function severityLabel($k) { return __(self::$severities[$k] ?? $k); }
    static function stateLabel($k)    { return __(self::$states[$k] ?? $k); }
}
