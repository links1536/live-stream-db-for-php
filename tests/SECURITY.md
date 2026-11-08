# API 敵対的テスト の 検証記録

## 概要

Codex は、認証回避、不正入力、署名改変、再送、XML エンティティ、SQL 断片 を 検証するテスト を 追加した。

Codex は、本体コード と 本体設定 を 変更していない。

追加テスト は、アプリ側 の 問題 を 再現する。

Codex は、アプリ側 の 失敗 を skip、期待例外、判定条件 の 緩和 で 隠していない。

## 検証範囲

| ファイル | ケース数 | 検証対象 |
| --- | ---: | --- |
| `Unit/Http/ApiSecurityTest.php` | 329 | 8 HTTP メソッド、4 パス、不正キー、数値風ハッシュ、パス変換、SQL・HTML 断片 |
| `Unit/Http/WebhookSecurityTest.php` | 127 | 署名、JSON、XML、型、日時、購読検証、再送、副作用 |
| `Integration/Http/ApiSecurityTest.php` | 298 | 実 HTTP、認証、CORS、パス正規化、SQL インジェクション、実 DB の 保存結果 |

単体テスト は、実際 の ルーター と コントローラー を 使用する。

単体テスト は、DB と 外部 API の インターフェース を モック に 置き換える。

単体テスト は、不正入力 の 拒否前 に 保存・削除・外部通信 が 発生した場合 も 失敗する。

HTTP テスト は、実際 の `public/index.php` と ルート設定 を 使用する。

HTTP テスト は、PHP に 到達する 7 メソッド を 検証する。

PHP 単体テスト は、TRACE を 含む 8 メソッド の 認証 を 検証する。

## 再現したアプリ側 の 問題

| ID | 入力条件 | 実際 の 結果 | 期待する結果 |
| --- | --- | --- | --- |
| S1 | TwitCasting の 不正 JSON、正しい署名値 と `movie: true` | HTTP 500 | HTTP 400、動画変更なし |
| S2 | 正しい HMAC と 配列型 challenge | HTTP 500、購読保存あり | HTTP 400、購読保存なし |
| S3 | 11 分前 の 正しい署名付き Twitch リクエスト | HTTP 200、購読保存あり | HTTP 403、購読保存なし |
| S4 | 同じ ID・本文・署名 の Twitch revocation | 購読削除・再登録 の 再実行 | 成功済み処理 の 重複抑止 |
| S5 | YouTube の 不正な updated と 正常な別 entry | 日時例外、正常 entry の 保存なし | 不正 entry の 除外、正常 entry の 保存 |
| S6 | libxml の 内部エラー処理 を 無効 にした後 の 不正 XML | 内部エラー処理 が 有効 のまま | 呼び出し前 の 設定復元 |
| S7 | 正しい VerifyToken と `hub.lease_seconds=9223372036854775807` | HTTP 200、購読保存あり | HTTP 400、購読保存なし |

S1 の JSON 解析エラー は、署名確認 の 前 に 発生する。

S2 の 購読保存 は、HTTP 500 の 応答前 に 発生する。

S3 の 単体テスト は、不正形式、相対日時、大幅な未来 の 受理 も 検出する。

S4 の 単体テスト は、外部 API を モック に 置き換える。

検証担当者 は、実際 の 購読登録 を 実行していない。

### 認証 の 前提

検証担当者 は、Twitch の 不正入力 に 正しいテスト用 HMAC を 付けている。

検証結果 は、署名検証 の 突破 を 示していない。

S3 の リプレイ条件 は、取得済み の 有効な署名付きリクエスト である。

S4 の 重複処理 は、正規 の 再配信 でも 発生する。

S7 の 検証担当者 は、正しいテスト用 VerifyToken を 使用している。

S3 と S4 の 期待値 は、[Twitch の リプレイ対策 と 重複処理](https://dev.twitch.tv/docs/eventsub/#guarding-against-replay-attacks) を 参照している。

将来日時 と 不正形式 の 拒否 は、追加 の 入力検証 として 定義している。

### 通過した検証

- 認証テスト は、署名なし、署名改変、重複ヘッダー による 偽装 を 拒否した。
- SQL 検証 は、事務所 の 絞り込み回避 と タレント削除 が 発生しないこと を 確認した。
- XML 検証 は、外部エンティティ が 更新対象 として 保存されないこと を 確認した。
- XML 検証 は、エンティティ の 大量展開 が 拒否されること を 確認した。
- 検証担当者 は、実ファイル と 外部 URL から 情報 を 取得していない。

## Nginx の 管理範囲

Nginx 本体 は、アプリ の 管理外 にある 外部依存 である。

リポジトリ は、Docker の 起動構成 と Nginx 設定 を 管理する。

Nginx は、TRACE を PHP への 転送前 に HTTP 405 で 拒否した。

TRACE の 40 ケース は、アプリ の 認証不具合 を 示していない。

Codex は、HTTP の アプリ認証テスト から TRACE の 40 ケース を 除外した。

PHP 単体テスト は、TRACE の 認証検証 を 維持している。

ユーザー は、誤分類した Issue #8 を 削除した。

Codex は、Issue #8 を 更新・再作成しない。

## 再現手順

### 単体テスト

1. 検証担当者 は、プロジェクト指定 の PHP コンテナ を 起動する。
2. 検証担当者 は、次 の コマンド を 実行する。
3. 検証担当者 は、検出した問題 と 既存エラー を 区別する。

```powershell
docker compose exec -T php vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php
docker compose exec -T php vendor/bin/phpunit tests/Unit/Http/WebhookSecurityTest.php
```

### HTTP テスト の 実行条件

- 検証担当者 は、新しい検証用コピー と 専用 DB を 使用する。
- 検証担当者 は、開発用 と 本番用 の HTTP サーバー を 指定しない。
- Web サーバー の `DB_NAME` と テスト の `TEST_DB_NAME` は、同じ専用 DB を 指定する。
- `TEST_DB_NAME` は、必須設定 である。
- テスト は、DB 名 の 末尾 `_test` を 検証する。
- `SECURITY_TEST_BASE_URL` は、`http://nginx` または localhost の 検証用 URL を 指定する。
- `SECURITY_TEST_API_KEY` は、検証用サーバー の `API_ACCESS_KEY` と 一致させる。
- HTTP テスト は、`SECURITY_TEST_BASE_URL` が 未設定 の場合 だけ skip する。

テスト の DB 接続 は、`TEST_DB_HOST`、`TEST_DB_PORT`、`TEST_DB_USER`、`TEST_DB_PASSWORD` を 優先する。

テスト の DB 接続 は、個別 の `TEST_DB_*` が 未設定 の場合、対応する `DB_*` を 使用する。

検証担当者 は、Web サーバー に 次 の 固定テスト設定 を 指定する。

```dotenv
API_ACCESS_KEY=security-test-access-key
CORS_ALLOWED_ORIGINS=https://allowed.example
YOUTUBE_WEBHOOK_VERIFY_TOKEN=verify-token
YOUTUBE_WEBHOOK_SECRET=youtube-secret
TWITCASTING_WEBHOOK_SIGNATURE=casting-signature
TWITCH_EVENTSUB_SECRET=eventsub-secret
```

検証担当者 は、その他 の 起動設定 を `.env.template` と DI 定義 に 合わせる。

検証担当者 は、外部 API 用 の 値 にも ダミー を 使用する。

検証環境 は、コンテナ から 外部 API への 通信 を 遮断する。

PHP の 拡張 は、プロジェクト の Dockerfile と 同じ構成 を 使用する。

1. 検証担当者 は、専用環境 の 設定値 を 確認する。
2. 検証担当者 は、次 の コマンド の DB 名 を Web 側 の `DB_NAME` に 合わせる。
3. 検証担当者 は、HTTP テスト を 実行する。

```powershell
docker compose exec -T -e SECURITY_TEST_BASE_URL=http://nginx -e SECURITY_TEST_API_KEY=security-test-access-key -e TEST_DB_NAME=livestreamdb_test php vendor/bin/phpunit tests/Integration/Http/ApiSecurityTest.php
```

HTTP テスト は、ランダムな ID の 検証データ だけ を 投入する。

HTTP テスト は、`finally` で 投入した行 だけ を 削除する。

HTTP テスト は、DB 全体 の 削除 と テーブル削除 を 実行しない。

削除文 の SQL 断片 は、HTTP の パスパラメータ に 入れる検証データ である。

## 検証結果

検証環境 は、PHP 8.5.9、Nginx 1.27.5、MariaDB 10.5.29 を 使用した。

検証環境 は、Composer の lock ファイル に従って 依存関係 を 導入した。

SSH 側 の 検証環境 は、rootless Podman の 内部ネットワーク と 新規 の 専用 DB を 使用した。

公開ポート は、localhost に 限定した。

Web ワーカー は、rootless コンテナ内 で ホスト所有者 に 対応するユーザー として 実行した。

検証担当者 は、所有者限定 の ディレクトリ権限 を 維持した。

Codex は、本体コード と ルート設定 を 変更していない。

| 追加テスト | 実行数 | 成功 | Failure | Error |
| --- | ---: | ---: | ---: | ---: |
| API 単体 | 329 | 329 | 0 | 0 |
| Webhook 単体 | 127 | 60 | 23 | 44 |
| HTTP 結合 | 298 | 293 | 5 | 0 |
| 合計 | 754 | 682 | 28 | 44 |

全テスト は、911 件 である。

検証結果 は、67 Error、28 Failure、2 Warning である。

追加分以外 の 23 Error は、次 の 既存テスト に 起因する。

- 既存 Twitch テスト は、削除済みクラス `RefreshTwitchVideos` を 参照し、8 件 が 失敗する。
- 既存永続化テスト は、削除済みテーブル `platform_videos` を 参照し、15 件 が 失敗する。

追加した不正入力 は、実装側 の 未定義配列キー など による Warning を 検出する。

追加した PHP 3 ファイル の 規約チェック は、成功した。

全体 の 規約チェック は、既存 の 18 違反 を 検出した。

PHPStan は、本体 の 配列要素型 に関する 既存 の 8 エラー を 検出した。

Codex は、既存エラー を 隠す設定変更 と 無関係な修正 を 実行していない。

## 期待値 の 根拠 と 未確定事項

API キー の 認証結果 は、AGENTS.md の HTTP 認証仕様 を 根拠 とする。

SQL 検証 は、事務所 の 絞り込み と データ保全 を 不変条件 とする。

Twitch challenge の 型検証 は、文字列 の challenge を 返す契約 を 根拠 とする。

Codex は、次 の 具体的な動作 を 仕様確認事項 として 扱う。

| 対象 | 未確定事項 | 現在 の テスト案 |
| --- | --- | --- |
| 不正 JSON・不正な構造 | HTTP 400 と HTTP 403 の 優先順位、未知イベント の 応答 | 不正入力 は HTTP 400 |
| Twitch の 日時 | 未来日時 の 許容差、古い通知 の 拒否コード | 大幅な未来 と 11 分前 を HTTP 403 |
| YouTube の 複数 entry | 不正 entry だけ を 除外する方針 と フィード全体 を 拒否する方針 | 正常な entry の 保存 を 継続 |
| YouTube の lease | 許容上限、範囲外 の 拒否 と 上限制限 の 選択 | 過大値 は HTTP 400、保存なし |

現在 の assertion は、改善案 の 再現条件 として 維持している。

Codex は、未確定 の 期待値 を 確定仕様 として 扱わない。

不合格件数 は、確定した不具合 の 件数 ではない。

PR レビュー は、確認済み の 実際の結果 と 未確定 の 期待値 を 区別する。

## Mutation Testing

検証担当者 は、PHP 8.5.9 の 隔離した一時コピー で キー比較 を 変更した。

変更対象 は、コピー内 の `hash_equals($this->key, $key)` である。

誤実装 は、コピー内 の 比較 を `($this->key == $key)` に 置換した。

本体ファイル の ハッシュ は、検証前後 で 一致した。

| 実行対象 | 対象テスト数 | 成功 | Failure | Error | skip | 終了コード |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 元 の 実装 | 1 | 1 | 0 | 0 | 0 | 0 |
| 隔離した誤実装 | 1 | 0 | 1 | 0 | 0 | 1 |

既存 の `testNumericLookingHashesCannotBypassStrictKeyComparison` は、誤実装 を 検出した。

1. 検証担当者 は、認証クラス を 検証専用ディレクトリ に コピーする。
2. 検証担当者 は、コピー内 の 比較 だけ を 緩い比較 に 置換する。
3. 検証担当者 は、コピー を `auto_prepend_file` で 先に読み込み、対象テスト を 実行する。
4. 検証担当者 は、本体ファイル の ハッシュ が 不変であること を 確認する。

```powershell
php vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php --filter testNumericLookingHashesCannotBypassStrictKeyComparison --no-progress
php -d auto_prepend_file=<隔離したコピーのパス> vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php --filter testNumericLookingHashesCannotBypassStrictKeyComparison --no-progress
```

## 実行コマンド と 終了状態

全テスト の 実行コマンド は、次 の とおりである。

```powershell
podman exec livestreamdb-security-php composer test -- --no-progress --log-junit results-all.xml
```

| 実行対象 | テスト数 | 成功 | Failure | Error | skip | 終了コード |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 全テスト | 911 | 816 | 28 | 67 | 0 | 2 |

追加 PHP の 規約チェック は、次 の コマンド で 成功した。

```powershell
podman exec livestreamdb-security-php php vendor/bin/phpcs tests/Unit/Http/ApiSecurityTest.php tests/Unit/Http/WebhookSecurityTest.php tests/Integration/Http/ApiSecurityTest.php
```

規約チェック の 終了コード は、0 である。

全体 の 規約チェック は、既存 の 18 違反 を 検出し、終了コード 3 を 返した。

PHPStan の 既存 の 8 エラー は、記録済みである。

SSH 側 の PHPStan 終了コード は、個別 に 記録していない。

### 未検証 の 重要ケース

- 同時受信 の 競合 と、重複抑止 の 永続化方式 は、未検証である。
- DB 書き込み途中 の 障害 と、タイムアウト時 の 状態回復 は、未検証である。
- 大容量本文 の 資源使用量 と、長時間 の 負荷耐性 は、未検証である。

## GitHub Issues

Codex は、GitHub App **LinksIssueBot** 名義 で Issue を 作成した。

Codex は、本文・ラベル・状態 を API から 再取得して 確認する。

Issue #8 は、ユーザー による 削除済み である。

文面更新 の 対象 は、残る 11 件 である。

| 対象 | Issue | ラベル |
| --- | --- | --- |
| S1 TwitCasting の 不正入力 | [#1](https://github.com/links1536/live-stream-db/issues/1) | bug |
| S2 Twitch challenge の 検証順序 | [#2](https://github.com/links1536/live-stream-db/issues/2) | bug |
| S3 Twitch の 日時検証 | [#3](https://github.com/links1536/live-stream-db/issues/3) | bug |
| S4 Twitch の 重複処理 | [#4](https://github.com/links1536/live-stream-db/issues/4) | bug |
| S5 YouTube の 不正日時 | [#5](https://github.com/links1536/live-stream-db/issues/5) | bug |
| S6 libxml の 設定復元 | [#6](https://github.com/links1536/live-stream-db/issues/6) | bug |
| S7 YouTube の lease 上限 | [#7](https://github.com/links1536/live-stream-db/issues/7) | bug |
| B1 既存 Twitch テスト の 削除済みクラス参照 | [#9](https://github.com/links1536/live-stream-db/issues/9) | bug |
| B2 既存永続化テスト の 削除済みテーブル参照 | [#10](https://github.com/links1536/live-stream-db/issues/10) | bug |
| B3 既存 PHPStan エラー | [#11](https://github.com/links1536/live-stream-db/issues/11) | enhancement |
| B4 既存コーディング規約違反 | [#12](https://github.com/links1536/live-stream-db/issues/12) | enhancement |
