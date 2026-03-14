# 🗳️ POLL — 방문자 피드백 설문 시스템

> PHP + MariaDB 기반의 방문자 피드백 수집 & 관리 도구

[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MariaDB](https://img.shields.io/badge/MariaDB-10.x-003545?style=flat-square&logo=mariadb&logoColor=white)](https://mariadb.org/)
[![Apache](https://img.shields.io/badge/Apache-2.4-D22128?style=flat-square&logo=apache&logoColor=white)](https://httpd.apache.org/)
[![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)

---

## 📖 목차

1. [프로젝트 개요](#-프로젝트-개요)
2. [기능 목록](#-기능-목록)
3. [기술 스택](#-기술-스택)
4. [프로젝트 구조](#-프로젝트-구조)
5. [DB 스키마](#-db-스키마)
6. [로컬 개발 환경 설정](#-로컬-개발-환경-설정)
7. [서버 배포 가이드](#-서버-배포-가이드)
8. [설정 파일 관리](#-설정-파일-관리)
9. [관리자 페이지 사용법](#-관리자-페이지-사용법)
10. [보안 주의사항](#-보안-주의사항)
11. [Git 브랜치 전략](#-git-브랜치-전략)
12. [트러블슈팅](#-트러블슈팅)

---

## 🎯 프로젝트 개요

웹사이트 방문자로부터 **구조화된 피드백**을 수집하고 **실시간 통계 대시보드**로 분석하는 경량 PHP 애플리케이션입니다.

| 구분 | URL |
|------|-----|
| 🌐 설문 페이지 (공개) | `https://timetostart.duckdns.org/POLL/` |
| 🔐 관리자 대시보드 | `https://timetostart.duckdns.org/POLL/admin.php` |
| 🗄️ DB 뷰어 | `https://timetostart.duckdns.org/DB/` |

---

## ✨ 기능 목록

### 설문 페이지 (`index.php`)
- **Q1** 유입 경로 다중 선택 (검색엔진 / 지인추천 / SNS / 광고)
- **Q2** 만족도 별점 선택 (1 ~ 5점)
- **Q3** 주관식 개선 의견 (최대 1,000자)
- 실시간 진행률 바 표시
- 제출 후 감사 화면 전환
- 모바일 반응형 레이아웃

### 관리자 대시보드 (`admin.php`)
- 세션 기반 로그인 인증
- 총 응답 수 / 평균 만족도 / 의견 수 통계 카드
- Q1 유입 경로 가로 막대 차트
- Q2 만족도 분포 차트 + 이모지 감성 표시
- 최근 14일 일별 응답 추이 차트
- 전체 응답 목록 테이블 + 개별 삭제
- 주관식 의견 모아보기 탭

---

## 🛠️ 기술 스택

| 레이어 | 기술 |
|--------|------|
| 서버 언어 | PHP 8.x |
| 데이터베이스 | MariaDB 10.x (MySQL 호환) |
| 웹 서버 | Apache 2.4 (Bitnami LAMP) |
| 프론트엔드 | Vanilla HTML / CSS / JavaScript |
| 폰트 | Google Fonts — Pretendard |
| 호스팅 | AWS Lightsail (Ubuntu) |
| 도메인 | DuckDNS (DDNS) |

---

## 📁 프로젝트 구조

```
c:\aws\                          # 로컬 프로젝트 루트
├── .gitignore                   # 민감 파일 Git 제외 목록
├── 설문.md                      # 설문 문항 정의 문서
├── index.html                   # 메인 홈페이지
├── network.html                 # 네트워크 정보 페이지
├── status.php                   # 서버 상태 확인
│
├── DB/                          # MariaDB 뷰어 앱
│   ├── index.php                # DB 뷰어 메인 (API + UI)
│   ├── db_config.php            # ❌ DB 접속 정보 (gitignore)
│   └── db_config.example.php   # ✅ 예시 설정 (GitHub용)
│
└── POLL/                        # 설문 시스템
    ├── index.php                # 설문 응답 페이지 (공개)
    ├── admin.php                # 관리자 대시보드
    ├── setup.php                # DB/테이블 초기화 스크립트
    ├── config.php               # ❌ 실제 설정 (gitignore)
    ├── config.example.php       # ✅ 예시 설정 (GitHub용)
    └── sample_data.sql          # ❌ 샘플 데이터 (gitignore)
```

> **❌** = GitHub에 올리지 않는 파일 &nbsp;|&nbsp; **✅** = GitHub에 올라가는 파일

---

## 🗄️ DB 스키마

데이터베이스명: **`POLL`** (utf8mb4_unicode_ci)

```sql
-- 응답 메인 테이블
CREATE TABLE responses (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip          VARCHAR(45)  NOT NULL,
    user_agent  VARCHAR(512),
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Q1: 유입 경로 (복수 선택 → 1행 = 1선택)
CREATE TABLE q1_source (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    response_id  INT UNSIGNED NOT NULL,
    source       ENUM('검색엔진','지인추천','SNS','광고') NOT NULL,
    FOREIGN KEY (response_id) REFERENCES responses(id) ON DELETE CASCADE
);

-- Q2: 만족도 (1~5점)
CREATE TABLE q2_rating (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    response_id  INT UNSIGNED NOT NULL,
    rating       TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    FOREIGN KEY (response_id) REFERENCES responses(id) ON DELETE CASCADE
);

-- Q3: 주관식 의견 (선택)
CREATE TABLE q3_comment (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    response_id  INT UNSIGNED NOT NULL,
    comment      TEXT,
    FOREIGN KEY (response_id) REFERENCES responses(id) ON DELETE CASCADE
);
```

> **관계**: `responses` 1 : N `q1_source` / `q2_rating` / `q3_comment`  
> 응답 삭제 시 관련 테이블 데이터도 CASCADE 자동 삭제됩니다.

---

## 💻 로컬 개발 환경 설정

### 사전 요구사항

- PHP 8.0 이상
- MariaDB 10.5 이상 (또는 MySQL 8.0+)
- Apache 또는 Nginx

### 1. 저장소 클론

```bash
git clone https://github.com/YOUR_USERNAME/YOUR_REPO.git
cd YOUR_REPO
```

### 2. 설정 파일 생성

```bash
# POLL 앱 설정
cp POLL/config.example.php POLL/config.php

# DB 뷰어 설정 (선택)
cp DB/db_config.example.php DB/db_config.php
```

`POLL/config.php`를 열어 실제 값으로 수정:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'POLL');

define('ADMIN_ID', 'admin');
define('ADMIN_PW', 'your_strong_password');
```

### 3. DB 초기화

```bash
# 브라우저 또는 curl로 setup.php 실행
curl http://localhost/POLL/setup.php

# 또는 MariaDB CLI 직접 실행
mysql -u root -p < POLL/setup.php  # (PHP 실행 환경 필요)
```

### 4. 로컬 서버 실행 (PHP 내장 서버)

```bash
php -S localhost:8000 -t .
# → http://localhost:8000/POLL/
```

---

## 🚀 서버 배포 가이드

### 서버 정보

| 항목 | 값 |
|------|-----|
| 플랫폼 | AWS Lightsail |
| OS | Ubuntu (Bitnami LAMP Stack) |
| 웹루트 | `/opt/bitnami/apache2/htdocs/` |
| MariaDB 경로 | `/opt/bitnami/mariadb/bin/` |
| SSH 사용자 | `bitnami` |

> ⚠️ SSH 접속 정보(IP, PEM 파일)는 `aws.txt`에 별도 보관하며 **Git에 포함되지 않습니다.**

### 배포 절차 (SCP + SSH)

```bash
# 1. 원격 디렉토리 생성
ssh -i "KEY.pem" bitnami@SERVER_IP \
  "sudo mkdir -p /opt/bitnami/apache2/htdocs/POLL && \
   sudo chown bitnami:daemon /opt/bitnami/apache2/htdocs/POLL"

# 2. 파일 업로드
scp -i "KEY.pem" POLL/index.php POLL/admin.php POLL/setup.php \
  bitnami@SERVER_IP:/opt/bitnami/apache2/htdocs/POLL/

# 3. 설정 파일 생성 (서버에서 직접)
ssh -i "KEY.pem" bitnami@SERVER_IP
nano /opt/bitnami/apache2/htdocs/POLL/config.php
# → 실제 비밀번호 입력 후 저장

# 4. DB 초기화 (최초 1회)
curl http://localhost/POLL/setup.php

# 5. 권한 설정
sudo chown bitnami:daemon /opt/bitnami/apache2/htdocs/POLL/*.php
sudo chmod 644 /opt/bitnami/apache2/htdocs/POLL/*.php
```

### GitHub Actions 자동 배포 (선택)

`.github/workflows/deploy.yml` 파일을 생성하면 `main` 브랜치 push 시 자동 배포 가능합니다. (SSH 키를 GitHub Secrets에 등록 필요)

---

## ⚙️ 설정 파일 관리

### `POLL/config.php` (서버 전용, Git 제외)

```php
<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_NAME', 'POLL');

define('ADMIN_ID', 'admin');
define('ADMIN_PW', 'YOUR_ADMIN_PASSWORD');
```

### `DB/db_config.php` (서버 전용, Git 제외)

```php
<?php
return [
    'host' => 'localhost',
    'user' => 'root',
    'pass' => 'YOUR_DB_PASSWORD',
    'name' => '',
];
```

---

## 🔐 관리자 페이지 사용법

1. `https://timetostart.duckdns.org/POLL/admin.php` 접속
2. `config.php`에 설정된 ID / PW로 로그인
3. 대시보드에서 실시간 응답 통계 확인
4. **전체 응답** 탭: 응답 목록 조회 및 개별 삭제
5. **의견 모아보기** 탭: 주관식 응답만 모아서 확인
6. 우측 상단 **로그아웃** 클릭

---

## 🔒 보안 주의사항

> GitHub에 절대 올리면 안 되는 파일들

| 파일 | 이유 |
|------|------|
| `POLL/config.php` | DB 비밀번호, 관리자 계정 |
| `DB/db_config.php` | DB 비밀번호 |
| `aws.txt` | 서버 IP, SSH 접속 명령어 |
| `*.pem` | SSH 개인키 |
| `*.sql` | 실제 사용자 데이터 |
| `*.tar.gz` | 서버 백업 |

### 보안 권장 사항

- [ ] 관리자 비밀번호는 **12자 이상 영숫자+특수문자** 조합 사용
- [ ] MariaDB `root` 계정 대신 **전용 DB 계정** 생성 권장
- [ ] `setup.php`는 초기 설정 후 **삭제 또는 접근 차단** 권장
- [ ] HTTPS 인증서 유지 (Let's Encrypt 자동 갱신 확인)
- [ ] 정기적으로 `git log`로 민감 정보 커밋 여부 점검

---

## 🌿 Git 브랜치 전략

```
main          ← 운영 배포용 (항상 안정 상태 유지)
  └── dev     ← 개발 통합 브랜치
       ├── feature/기능명   ← 기능 개발
       └── fix/버그명       ← 버그 수정
```

### 커밋 메시지 컨벤션

```
feat:     새로운 기능 추가
fix:      버그 수정
security: 보안 관련 변경
style:    코드 포맷/스타일 수정 (기능 변화 없음)
refactor: 코드 리팩토링
docs:     문서 수정
chore:    빌드, 설정 파일 수정
```

### 커밋 이력

```
* 875da2c  security: GitHub 배포를 위한 보안 강화
* e7aa001  feat: POLL 설문조사 앱 초기 커밋
* 1265a13  feat: initial commit - Hello World, DB Navigator
```

---

## 🔧 트러블슈팅

### `config.php` 파일을 찾을 수 없다는 오류

```
Fatal error: require_once(): Failed opening required '.../config.php'
```

→ `config.example.php`를 복사해 `config.php`를 생성하고 실제 값을 입력하세요.

```bash
cp POLL/config.example.php POLL/config.php
```

---

### MariaDB CLI 경로 오류 (`mysql: command not found`)

Bitnami 환경에서는 시스템 PATH에 MariaDB가 없을 수 있습니다.

```bash
# 전체 경로로 실행
/opt/bitnami/mariadb/bin/mariadb -u root -p

# 또는 PATH 추가 (~/.bashrc)
export PATH="/opt/bitnami/mariadb/bin:$PATH"
```

---

### 설문 제출 후 DB에 저장 안 됨

1. `setup.php`를 실행해 테이블이 생성되었는지 확인
2. `config.php`의 DB 접속 정보 확인
3. MariaDB 서비스 상태 확인:
   ```bash
   sudo /opt/bitnami/ctlscript.sh status mariadb
   sudo /opt/bitnami/ctlscript.sh restart mariadb
   ```

---

### 관리자 로그인이 안 됨

- `config.php`의 `ADMIN_ID`, `ADMIN_PW` 값 재확인
- 세션 파일 권한 문제일 경우:
  ```bash
  sudo chmod 777 /tmp  # 임시 해결
  ```

---

### Git에서 `aws.txt`가 보인다면

이미 커밋에 포함된 경우 히스토리 삭제가 필요합니다:

```bash
git filter-branch --force --index-filter \
  "git rm --cached --ignore-unmatch aws.txt" \
  --prune-empty --tag-name-filter cat -- --all
git push origin --force --all
```

---

## 📝 라이선스

MIT License — 자유롭게 사용, 수정, 배포 가능합니다.

---

<div align="center">
  Made with ❤️ | Deployed on AWS Lightsail | 2026
</div>
