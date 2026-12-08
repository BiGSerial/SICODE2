<?php
use Illuminate\Support\Facades\{DB, Schema};
$bt = json_decode(file_get_contents('/tmp/tbl_before.json'), true); $rb = json_decode(file_get_contents('/tmp/rows_before.json'), true);
foreach (Schema::getTableListing() as $t) {
    $t = preg_replace('/^[^.]+\./', '', $t);
    if (!isset($bt['tables'][$t])) continue;
    $b = $bt['tables'][$t];
    if (isset($b['max_id'])) {
        $cur = DB::table($t)->max('id');
        if ($cur > $b['max_id']) { $n = DB::table($t)->where('id', '>', $b['max_id'])->delete(); echo "removidas $n linha(s) novas em $t\n"; }
    }
}
foreach ($rb['work_reports'] as $wr) { $id = $wr['id']; unset($wr['id']); echo 'work_reports ', $id, ' restaurado: ', DB::table('work_reports')->where('id', $id)->update($wr), "\n"; }
// verificação: linhas atualizadas desde o retrato, nas tabelas com updated_at
$since = $bt['at'];
foreach (Schema::getTableListing() as $t) {
    $t = preg_replace('/^[^.]+\./', '', $t);
    if (!isset($bt['tables'][$t])) continue;
    try { if (in_array('updated_at', Schema::getColumnListing($t))) { $n = DB::table($t)->where('updated_at', '>=', $since)->count(); if ($n) echo "atualizadas desde o retrato em $t: $n\n"; } } catch (\Throwable $e) {}
}
echo "fim\n";
