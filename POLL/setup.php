<?php
require_once __DIR__ . '/config.php';
$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;

try {
    $pdo = new PDO("mysql:host=$db_host;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. DB 생성
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `POLL` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `POLL`");

    // 2. 응답 메인 테이블
    $pdo->exec("CREATE TABLE IF NOT EXISTS `responses` (
        `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `ip`         VARCHAR(45) NOT NULL,
        `user_agent` VARCHAR(512),
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 3. Q1 - 유입 경로 (다중선택, 1행 = 1선택)
    $pdo->exec("CREATE TABLE IF NOT EXISTS `q1_source` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `response_id` INT UNSIGNED NOT NULL,
        `source`      ENUM('검색엔진','지인추천','SNS','광고') NOT NULL,
        FOREIGN KEY (`response_id`) REFERENCES `responses`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 4. Q2 - 만족도 (1~5)
    $pdo->exec("CREATE TABLE IF NOT EXISTS `q2_rating` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `response_id` INT UNSIGNED NOT NULL,
        `rating`      TINYINT UNSIGNED NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
        FOREIGN KEY (`response_id`) REFERENCES `responses`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 5. Q3 - 주관식 의견
    $pdo->exec("CREATE TABLE IF NOT EXISTS `q3_comment` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `response_id` INT UNSIGNED NOT NULL,
        `comment`     TEXT,
        FOREIGN KEY (`response_id`) REFERENCES `responses`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    echo "<h2 style='font-family:sans-serif;color:green'>✅ 설정 완료!</h2>";
    echo "<ul style='font-family:sans-serif'>";
    echo "<li>DB <b>POLL</b> 생성 완료</li>";
    echo "<li>테이블 <b>responses</b>, <b>q1_source</b>, <b>q2_rating</b>, <b>q3_comment</b> 생성 완료</li>";
    echo "</ul>";
    echo "<p style='font-family:sans-serif'><a href='index.php'>→ 설문 페이지로 이동</a> | <a href='admin.php'>→ 관리자 페이지로 이동</a></p>";

} catch (PDOException $e) {
    echo "<h2 style='color:red'>❌ 오류</h2><pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}
