--TEST--
leveldb - prefetchAsync, reads which don't wait for async writes, and flushAsync without waiting
--SKIPIF--
<?php include 'skipif.inc'; ?>
--FILE--
<?php
$path = __DIR__ . '/leveldb-prefetch-async.test-db';
$db = new LevelDB($path, ["block_size" => 256]);
for ($i = 0; $i < 500; ++$i) {
	$db->put(sprintf("%04d", $i) . "a", str_repeat("a", 100));
	$db->put(sprintf("%04d", $i) . "b", "b$i");
}
unset($db);

$db = new LevelDB($path, ["block_size" => 256]);
$prefixes = array_map(function($i){ return sprintf("%04d", $i); }, range(0, 499));
var_dump($db->prefetchAsync($prefixes) > 0);
// Reads and writes work while the background thread is busy
$ok = true;
for ($i = 0; $i < 500; ++$i) {
	$db->put(sprintf("%04d", $i) . "b", "new$i");
	$ok = $ok && $db->get(sprintf("%04d", $i) . "a") === str_repeat("a", 100) && $db->get(sprintf("%04d", $i) . "b") === "new$i";
}
var_dump($ok);
var_dump($db->prefetchAsync([]));
var_dump($db->prefetchAsync(array_fill(0, 5000, "0001")) <= 1024); // the queue is bounded
foreach ([[""], [str_repeat("x", 33)], [1]] as $bad) {
	try {
		$db->prefetchAsync($bad);
	} catch (LevelDBException $e) {
		echo $e->getMessage(), "\n";
	}
}
// Unrelated keys can be read while writes are running, and the writes are all there in the end
$db->put("other", "x");
for ($i = 0; $i < 300; ++$i) {
	$batch = new LevelDBWriteBatch();
	$batch->put("async$i", str_repeat("z", 5000));
	$db->writeAsync($batch, [], true);
	if ($db->get("other", ["wait_async" => false]) !== "x") echo "Wrong value\n";
}
while (!$db->flushAsync(false)) usleep(1000);
var_dump($db->get("async299", ["wait_async" => false]) === str_repeat("z", 5000));
// Closing with a full queue must not crash
$db->prefetchAsync($prefixes);
unset($db);

$db = new LevelDB($path . "2", ["comparator" => "strcmp"]);
var_dump($db->prefetchAsync(["a"]));
unset($db);
?>
--CLEAN--
<?php
LevelDB::destroy(__DIR__ . '/leveldb-prefetch-async.test-db');
LevelDB::destroy(__DIR__ . '/leveldb-prefetch-async.test-db2');
?>
--EXPECT--
bool(true)
bool(true)
int(0)
bool(true)
Prefixes must be strings of 1 to 32 bytes
Prefixes must be strings of 1 to 32 bytes
Prefixes must be strings of 1 to 32 bytes
bool(true)
int(0)
