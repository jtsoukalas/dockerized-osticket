<?php
/*
 * Builds an osTicket plugin phar from its source directory.
 *
 *   php -d phar.readonly=0 plugins/src/build.php auth-2fa
 *
 * Reads   plugins/src/<name>/
 * Writes  plugins/<name>.phar
 */
if (PHP_SAPI !== 'cli')
    exit(1);

if ($argc !== 2 || !preg_match('/^[a-z0-9-]+$/', $argv[1])) {
    fwrite(STDERR, "usage: php -d phar.readonly=0 {$argv[0]} <plugin-name>\n");
    exit(1);
}
if (ini_get('phar.readonly')) {
    fwrite(STDERR, "phar.readonly is on: run with php -d phar.readonly=0\n");
    exit(1);
}

$name = $argv[1];
$root = dirname(__DIR__, 2);
$src = __DIR__ . "/$name";
if (!is_file("$src/plugin.php")) {
    fwrite(STDERR, "No plugin source at $src\n");
    exit(1);
}

$out = "$root/plugins/$name.phar";
$tmp = sys_get_temp_dir() . "/$name-" . getmypid() . '.phar';
@unlink($tmp);
$phar = new Phar($tmp);
$phar->startBuffering();
// Skip dotfiles such as .DS_Store
$phar->buildFromDirectory($src, '#^(?!.*/\.)[^\0]*$#');
$phar->setStub('<?php __HALT_COMPILER(); ?>');
$phar->setSignatureAlgorithm(Phar::SHA256);
$phar->stopBuffering();
$count = count($phar);
unset($phar);

if (!copy($tmp, $out)) {
    fwrite(STDERR, "Could not write $out\n");
    unlink($tmp);
    exit(1);
}
unlink($tmp);
echo "wrote $out ($count files)\n";
