<?php

namespace osTicket\Mail;

class NativeMailbox {
    private $account;
    private $connection;
    private $mailbox;
    private $protocol;

    public function __construct(AccountSetting $setting) {
        if (!function_exists('imap_open'))
            throw new Exception('PHP IMAP extension is required');

        $this->account = $setting;
        $this->protocol = strtolower($setting->getProtocol());
        $this->mailbox = $this->buildMailbox($setting);

        $credentials = $setting->getAuthCredentials();
        $username = $credentials->getUsername();
        $password = method_exists($credentials, 'getPassword')
            ? $credentials->getPassword() : '';
        $this->connection = @imap_open($this->mailbox, $username, $password);

        if (!$this->connection)
            throw new Exception($this->lastError('Unable to connect to mailbox'));
    }

    private function buildMailbox(AccountSetting $setting) {
        $flags = [];
        $ssl = $setting->getSsl();
        if ($ssl === 'ssl')
            $flags[] = 'ssl';
        elseif ($ssl === 'tls')
            $flags[] = 'tls';

        if (!$flags)
            $flags[] = 'notls';

        $protocol = $this->protocol === 'pop' ? 'pop3' : 'imap';
        $flags[] = 'novalidate-cert';
        return sprintf('{%s:%d/%s/%s}INBOX',
            $setting->getHost(), $setting->getPort(), $protocol,
            implode('/', $flags));
    }

    private function lastError($fallback) {
        $errors = imap_errors();
        return $errors ? implode('; ', $errors) : $fallback;
    }

    private function folderMailbox($folder) {
        return preg_replace('/INBOX$/i', $folder, $this->mailbox);
    }

    public function selectFolder($folder) {
        if (!imap_reopen($this->connection, $this->folderMailbox($folder)))
            throw new Exception($this->lastError("Unable to select mailbox: {$folder}"));
        return true;
    }

    public function countMessages() {
        return (int) imap_num_msg($this->connection);
    }

    public function getRawHeader($id) {
        // imap_fetchheader() only accepts FT_UID|FT_PREFETCHTEXT|FT_INTERNAL
        // (PHP 8 throws ValueError on FT_PEEK); fetching headers never sets \Seen.
        return imap_fetchheader($this->connection, $id);
    }

    public function getRawEmail($id) {
        return $this->getRawHeader($id) . "\r\n" .
            imap_body($this->connection, $id, FT_PEEK);
    }

    public function markAsSeen($id) {
        if ($this->protocol !== 'pop')
            imap_setflag_full($this->connection, (string) $id, '\\Seen');
        return true;
    }

    public function moveMessage($id, $folder) {
        if (!imap_mail_move($this->connection, (string) $id, $folder))
            throw new Exception($this->lastError("Unable to move message to: {$folder}"));
        return true;
    }

    public function removeMessage($id) {
        if (!imap_delete($this->connection, (string) $id))
            throw new Exception($this->lastError('Unable to delete message'));
        return true;
    }

    public function expunge() {
        return (bool) imap_expunge($this->connection);
    }

    public function noop() {
        return (bool) imap_ping($this->connection);
    }

    public function getHostInfo() {
        return $this->account->getHostInfo();
    }

    public function getFolders($rootFolder = null) {
        // List from the server root ("{host:port/flags}"), not "{...}INBOX",
        // otherwise only INBOX itself is returned.
        $reference = preg_replace('/INBOX$/i', '', $this->mailbox);
        $folders = imap_list($this->connection, $reference, '*');
        if ($folders === false)
            return [];

        return array_map(function($folder) use ($reference) {
            return str_replace($reference, '', imap_mutf7_to_utf8($folder));
        }, $folders);
    }

    public function hasFolder($folder, $rootFolder = null) {
        return in_array(strtolower($folder), array_map('strtolower',
            $this->getFolders($rootFolder)), true);
    }

    public function createFolder($folder, $parentFolder = null) {
        $mailbox = $this->folderMailbox($folder);
        return (bool) imap_createmailbox($this->connection,
            imap_utf8_to_mutf7($mailbox));
    }

    public function __destruct() {
        if ($this->connection)
            @imap_close($this->connection);
    }
}
