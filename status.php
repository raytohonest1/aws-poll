<?php
header('Content-Type: application/json');

function get_server_stats() {
    // Uptime
    $uptime = shell_exec('uptime -p');

    // CPU Load
    $load = sys_getloadavg();

    // Memory
    $free = shell_exec('free -m');
    $free = (string)trim($free);
    $free_arr = explode("\n", $free);
    $mem = explode(" ", preg_replace("/\s+/", " ", $free_arr[1]));
    $mem_total = $mem[1];
    $mem_used = $mem[2];
    $mem_percent = round(($mem_used / $mem_total) * 100, 2);

    // Disk
    $disk_total = disk_total_space("/");
    $disk_free = disk_free_space("/");
    $disk_used = $disk_total - $disk_free;
    $disk_percent = round(($disk_used / $disk_total) * 100, 2);

    return [
        'uptime' => $uptime,
        'cpu_load' => $load[0],
        'mem_total' => $mem_total . ' MB',
        'mem_used' => $mem_used . ' MB',
        'mem_percent' => $mem_percent,
        'disk_percent' => $disk_percent,
        'timestamp' => date('H:i:s')
    ];
}

echo json_encode(get_server_stats());
