<?php
use Illuminate\Support\Facades\{DB, Schema};
$out = ['at' => now()->toDateTimeString(), 'tables' => []];
foreach (Schema::getTableListing() as $t) {
    $t = preg_replace('/^[^.]+\./', '', $t);
    if (in_array($t, ['migrations', 'sessions', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'telescope_entries'])) continue;
    try {
        $cols = Schema::getColumnListing($t);
        $row = ['count' => DB::table($t)->count()];
        if (in_array('id', $cols)) { $type = Schema::getColumnType($t, 'id'); if (in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint'])) $row['max_id'] = DB::table($t)->max('id'); }
        $out['tables'][$t] = $row;
    } catch (\Throwable $e) {}
}
file_put_contents(getenv('SNAPT_OUT') ?: '/tmp/tbl.json', json_encode($out));
echo 'tabelas: ', count($out['tables']), "\n";
