--TEST--
leveldb - writeAsync is FIFO linearizable with reads, iterators, snapshots and flushAsync
--SKIPIF--
<?php include 'skipif.inc'; ?>
--FILE--
<?php
$leveldb_path = __DIR__ . '/leveldb-write-async.test-db';
$db = new LevelDB($leveldb_path);

// 1. Queued async writes with consume=true are immediately visible on get() via read barrier
for ($i = 0; $i < 200; ++$i) {
	$batch = new LevelDBWriteBatch();
	$batch->put("k_$i", "v_$i");
	$db->writeAsync($batch, [], true);
}
// Overwrite k_42 in FIFO order (must see final value "v_42_final")
$b1 = new LevelDBWriteBatch();
$b1->put("k_42", "v_42_mid");
$db->writeAsync($b1, [], false);
$b2 = new LevelDBWriteBatch();
$b2->put("k_42", "v_42_final");
$b2->delete("k_10");
$db->writeAsync($b2, [], true);

var_dump($db->get("k_0") === "v_0");
var_dump($db->get("k_199") === "v_199");
var_dump($db->get("k_42") === "v_42_final");
var_dump($db->get("k_10") === false);

// 2. Non-consumed batch can still be reused
$db->write($b1);
var_dump($db->get("k_42") === "v_42_mid");

// 3. Explicit flushAsync + iterator visibility
$b3 = new LevelDBWriteBatch();
$b3->put("z_last", "ok");
$db->writeAsync($b3, [], true);
var_dump($db->flushAsync());

$it = $db->getIterator();
$it->seek("z_last");
var_dump($it->valid() && $it->key() === "z_last" && $it->current() === "ok");

// 4. Unconstructed write batch must throw LevelDBException cleanly instead of crashing
$uninit = (new ReflectionClass(LevelDBWriteBatch::class))->newInstanceWithoutConstructor();
try {
	$db->writeAsync($uninit, [], true);
	echo "FAIL uninit\n";
} catch (LevelDBException $e) {
	echo "uninit:ok\n";
}
var_dump(defined("LEVELDB_HAS_ASYNC_WRITE") && LEVELDB_HAS_ASYNC_WRITE === 1);
unset($it, $db);
?>
--CLEAN--
<?php
$leveldb_path = __DIR__ . '/leveldb-write-async.test-db';
LevelDB::destroy($leveldb_path);
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
uninit:ok
bool(true)
