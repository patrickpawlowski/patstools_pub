<?php
$source = file_get_contents(__DIR__ . '/../sugarutils.php');
if (!preg_match('/    private function chooseWatchSQLLog\(\): \?string \{.*?\n    \}/s', $source, $match)) {
    throw new RuntimeException('Log selection method not found.');
}
eval('class WatchSQLLogHarness {
    public $answer = "";
    public function ask($prompt) { return $this->answer; }
    public function echoc($text, $color) {}
    public function ensureCloudSupportFolder() { if (!is_dir("cloud_support")) mkdir("cloud_support", 0700); }
    public function run() { return $this->chooseWatchSQLLog(); }
' . $match[0] . '}');
function check($condition) { if (!$condition) throw new RuntimeException('Watch SQL log assertion failed.'); }
$root = sys_get_temp_dir() . '/watch-log-test-' . bin2hex(random_bytes(8));
$cwd = getcwd();
mkdir($root, 0700);
try {
    chdir($root);
    $test = new WatchSQLLogHarness();
    check($test->run() === './cloud_support/watch_sql.log');
    check(is_file('cloud_support/watch_sql.log'));
    $test->answer = 'watch_sql.log';
    file_put_contents('watch_sql.log', 'existing log');
    check($test->run() === 'watch_sql.log');
    check(file_get_contents('watch_sql.log') === 'existing log');
    $test->answer = $root . '/absolute.log';
    check($test->run() === $root . '/absolute.log');
    $test->answer = 'missing/folder/log.txt';
    check($test->run() === null);
    $test->answer = 'https://example.com/log';
    check($test->run() === null);
    echo "Watch SQL default, relative, absolute, append and invalid path tests passed.\n";
} finally {
    chdir($cwd);
    foreach (['cloud_support/watch_sql.log', 'watch_sql.log', 'absolute.log'] as $path) {
        if (is_file($root . '/' . $path)) unlink($root . '/' . $path);
    }
    rmdir($root . '/cloud_support');
    rmdir($root);
}
