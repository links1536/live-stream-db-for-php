# APIの敵対的テストの検証記録

## 概要

Codexは、認証回避、不正入力、署名改変、再送、XMLエンティティ、SQL断片を検証するテストを追加した。

Codexは、本体コードと本体設定を変更していない。

追加テストは、アプリ側の問題を再現する。

Codexは、アプリ側の失敗をskip、期待例外、判定条件の緩和で隠していない。

## 検証範囲

| ファイル | ケース数 | 検証対象 |
| --- | ---: | --- |
| `Unit/Http/ApiSecurityTest.php` | 329 | 8 HTTPメソッド、4パス、不正キー、数値風ハッシュ、パス変換、SQL・HTML断片 |
| `Unit/Http/WebhookSecurityTest.php` | 127 | 署名、JSON、XML、型、日時、購読検証、再送、副作用 |
| `Integration/Http/ApiSecurityTest.php` | 298 | 実HTTP、認証、CORS、パス正規化、SQLインジェクション、実DBの保存結果 |

単体テストは、実際のルーターとコントローラーを使用する。

単体テストは、DBと外部APIのインターフェースをモックに置き換える。

単体テストは、不正入力の拒否前に保存・削除・外部通信が発生した場合も失敗する。

HTTPテストは、実際の`public/index.php`とルート設定を使用する。

HTTPテストは、PHPに到達する7メソッドを検証する。

PHP単体テストは、TRACEを含む8メソッドの認証を検証する。

## 再現したアプリ側の問題

| ID | 入力条件 | 実際の結果 | 期待する結果 |
| --- | --- | --- | --- |
| S1 | TwitCastingの不正JSON、正しい署名値と`movie: true` | HTTP 500 | HTTP 400、動画変更なし |
| S2 | 正しいHMACと配列型challenge | HTTP 500、購読保存あり | HTTP 400、購読保存なし |
| S3 | 11分前の正しい署名付きTwitchリクエスト | HTTP 200、購読保存あり | HTTP 403、購読保存なし |
| S4 | 同じID・本文・署名のTwitch revocation | 購読削除・再登録の再実行 | 成功済み処理の重複抑止 |
| S5 | YouTubeの不正なupdatedと正常な別entry | 日時例外、正常entryの保存なし | 不正entryの除外、正常entryの保存 |
| S6 | libxmlの内部エラー処理を無効にした後の不正XML | 内部エラー処理が有効のまま | 呼び出し前の設定復元 |
| S7 | 正しいVerifyTokenと`hub.lease_seconds=9223372036854775807` | HTTP 200、購読保存あり | HTTP 400、購読保存なし |

S1のJSON解析エラーは、署名確認の前に発生する。

S2の購読保存は、HTTP 500の応答前に発生する。

S3の単体テストは、不正形式、相対日時、大幅な未来の受理も検出する。

S4の単体テストは、外部APIをモックに置き換える。

検証担当者は、実際の購読登録を実行していない。

### 認証の前提

検証担当者は、Twitchの不正入力に正しいテスト用HMACを付けている。

検証結果は、署名検証の突破を示していない。

S3のリプレイ条件は、取得済みの有効な署名付きリクエストである。

S4の重複処理は、正規の再配信でも発生する。

S7の検証担当者は、正しいテスト用VerifyTokenを使用している。

S3とS4の期待値は、[Twitchのリプレイ対策と重複処理](https://dev.twitch.tv/docs/eventsub/#guarding-against-replay-attacks)を参照している。

将来日時と不正形式の拒否は、追加の入力検証として定義している。

### 通過した検証

- 認証テストは、署名なし、署名改変、重複ヘッダーによる偽装を拒否した。
- SQL検証は、事務所の絞り込み回避とタレント削除が発生しないことを確認した。
- XML検証は、外部エンティティが更新対象として保存されないことを確認した。
- XML検証は、エンティティの大量展開が拒否されることを確認した。
- 検証担当者は、実ファイルと外部URLから情報を取得していない。

## Nginxの管理範囲

Nginx本体は、アプリの管理外にある外部依存である。

リポジトリは、Dockerの起動構成とNginx設定を管理する。

Nginxは、TRACEをPHPへの転送前にHTTP 405で拒否した。

TRACEの40ケースは、アプリの認証不具合を示していない。

Codexは、HTTPのアプリ認証テストからTRACEの40ケースを除外した。

PHP単体テストは、TRACEの認証検証を維持している。

ユーザーは、誤分類したIssue #8を削除した。

Codexは、Issue #8を更新・再作成しない。

## 再現手順

### 単体テスト

1. 検証担当者は、プロジェクト指定のPHPコンテナを起動する。
2. 検証担当者は、次のコマンドを実行する。
3. 検証担当者は、検出した問題と既存エラーを区別する。

```powershell
docker compose exec -T php vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php
docker compose exec -T php vendor/bin/phpunit tests/Unit/Http/WebhookSecurityTest.php
```

### HTTPテストの実行条件

- 検証担当者は、新しい検証用コピーと専用DBを使用する。
- 検証担当者は、開発用と本番用のHTTPサーバーを指定しない。
- Webサーバーの`DB_NAME`とテストの`TEST_DB_NAME`は、同じ専用DBを指定する。
- `TEST_DB_NAME`は、必須設定である。
- テストは、DB名の末尾`_test`を検証する。
- `SECURITY_TEST_BASE_URL`は、`http://nginx`またはlocalhostの検証用URLを指定する。
- `SECURITY_TEST_API_KEY`は、検証用サーバーの`API_ACCESS_KEY`と一致させる。
- HTTPテストは、`SECURITY_TEST_BASE_URL`が未設定の場合だけskipする。

テストのDB接続は、`TEST_DB_HOST`、`TEST_DB_PORT`、`TEST_DB_USER`、`TEST_DB_PASSWORD`を優先する。

テストのDB接続は、個別の`TEST_DB_*`が未設定の場合、対応する`DB_*`を使用する。

検証担当者は、Webサーバーに次の固定テスト設定を指定する。

```dotenv
API_ACCESS_KEY=security-test-access-key
CORS_ALLOWED_ORIGINS=https://allowed.example
YOUTUBE_WEBHOOK_VERIFY_TOKEN=verify-token
YOUTUBE_WEBHOOK_SECRET=youtube-secret
TWITCASTING_WEBHOOK_SIGNATURE=casting-signature
TWITCH_EVENTSUB_SECRET=eventsub-secret
```

検証担当者は、その他の起動設定を`.env.template`とDI定義に合わせる。

検証担当者は、外部API用の値にもダミーを使用する。

検証環境は、コンテナから外部APIへの通信を遮断する。

PHPの拡張は、プロジェクトのDockerfileと同じ構成を使用する。

1. 検証担当者は、専用環境の設定値を確認する。
2. 検証担当者は、次のコマンドのDB名をWeb側の`DB_NAME`に合わせる。
3. 検証担当者は、HTTPテストを実行する。

```powershell
docker compose exec -T -e SECURITY_TEST_BASE_URL=http://nginx -e SECURITY_TEST_API_KEY=security-test-access-key -e TEST_DB_NAME=livestreamdb_test php vendor/bin/phpunit tests/Integration/Http/ApiSecurityTest.php
```

HTTPテストは、ランダムなIDの検証データだけを投入する。

HTTPテストは、`finally`で投入した行だけを削除する。

HTTPテストは、DB全体の削除とテーブル削除を実行しない。

削除文のSQL断片は、HTTPのパスパラメータに入れる検証データである。

## 検証結果

検証環境は、PHP 8.5.9、Nginx 1.27.5、MariaDB 10.5.29を使用した。

検証環境は、Composerのlockファイルに従って依存関係を導入した。

SSH側の検証環境は、rootless Podmanの内部ネットワークと新規の専用DBを使用した。

公開ポートは、localhostに限定した。

Webワーカーは、rootlessコンテナ内でホスト所有者に対応するユーザーとして実行した。

検証担当者は、所有者限定のディレクトリ権限を維持した。

Codexは、本体コードとルート設定を変更していない。

| 追加テスト | 実行数 | 成功 | Failure | Error |
| --- | ---: | ---: | ---: | ---: |
| API単体 | 329 | 329 | 0 | 0 |
| Webhook単体 | 127 | 60 | 23 | 44 |
| HTTP結合 | 298 | 293 | 5 | 0 |
| 合計 | 754 | 682 | 28 | 44 |

全テストは、911件である。

検証結果は、67 Error、28 Failure、2 Warningである。

追加分以外の23 Errorは、次の既存テストに起因する。

- 既存Twitchテストは、削除済みクラス`RefreshTwitchVideos`を参照し、8件が失敗する。
- 既存永続化テストは、削除済みテーブル`platform_videos`を参照し、15件が失敗する。

追加した不正入力は、実装側の未定義配列キーなどによるWarningを検出する。

追加したPHP 3ファイルの規約チェックは、成功した。

全体の規約チェックは、既存の18違反を検出した。

PHPStanは、本体の配列要素型に関する既存の8エラーを検出した。

Codexは、既存エラーを隠す設定変更と無関係な修正を実行していない。

## 期待値の根拠と未確定事項

APIキーの認証結果は、AGENTS.mdのHTTP認証仕様を根拠とする。

SQL検証は、事務所の絞り込みとデータ保全を不変条件とする。

Twitch challengeの型検証は、文字列のchallengeを返す契約を根拠とする。

Codexは、次の具体的な動作を仕様確認事項として扱う。

| 対象 | 未確定事項 | 現在のテスト案 |
| --- | --- | --- |
| 不正JSON・不正な構造 | HTTP 400とHTTP 403の優先順位、未知イベントの応答 | 不正入力はHTTP 400 |
| Twitchの日時 | 未来日時の許容差、古い通知の拒否コード | 大幅な未来と11分前をHTTP 403 |
| YouTubeの複数entry | 不正entryだけを除外する方針とフィード全体を拒否する方針 | 正常なentryの保存を継続 |
| YouTubeのlease | 許容上限、範囲外の拒否と上限制限の選択 | 過大値はHTTP 400、保存なし |

現在のassertionは、改善案の再現条件として維持している。

Codexは、未確定の期待値を確定仕様として扱わない。

不合格件数は、確定した不具合の件数ではない。

PRレビューは、確認済みの実際の結果と未確定の期待値を区別する。

## Mutation Testing

検証担当者は、PHP 8.5.9の隔離した一時コピーでキー比較を変更した。

変更対象は、コピー内の`hash_equals($this->key, $key)`である。

誤実装は、コピー内の比較を`($this->key == $key)`に置換した。

本体ファイルのハッシュは、検証前後で一致した。

| 実行対象 | 対象テスト数 | 成功 | Failure | Error | skip | 終了コード |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 元の実装 | 1 | 1 | 0 | 0 | 0 | 0 |
| 隔離した誤実装 | 1 | 0 | 1 | 0 | 0 | 1 |

既存の`testNumericLookingHashesCannotBypassStrictKeyComparison`は、誤実装を検出した。

1. 検証担当者は、認証クラスを検証専用ディレクトリにコピーする。
2. 検証担当者は、コピー内の比較だけを緩い比較に置換する。
3. 検証担当者は、コピーを`auto_prepend_file`で先に読み込み、対象テストを実行する。
4. 検証担当者は、本体ファイルのハッシュが不変であることを確認する。

```powershell
php vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php --filter testNumericLookingHashesCannotBypassStrictKeyComparison --no-progress
php -d auto_prepend_file=<隔離したコピーのパス> vendor/bin/phpunit tests/Unit/Http/ApiSecurityTest.php --filter testNumericLookingHashesCannotBypassStrictKeyComparison --no-progress
```

## 実行コマンドと終了状態

全テストの実行コマンドは、次のとおりである。

```powershell
podman exec livestreamdb-security-php composer test -- --no-progress --log-junit results-all.xml
```

| 実行対象 | テスト数 | 成功 | Failure | Error | skip | 終了コード |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 全テスト | 911 | 816 | 28 | 67 | 0 | 2 |

追加PHPの規約チェックは、次のコマンドで成功した。

```powershell
podman exec livestreamdb-security-php php vendor/bin/phpcs tests/Unit/Http/ApiSecurityTest.php tests/Unit/Http/WebhookSecurityTest.php tests/Integration/Http/ApiSecurityTest.php
```

規約チェックの終了コードは、0である。

全体の規約チェックは、既存の18違反を検出し、終了コード3を返した。

PHPStanの既存の8エラーは、記録済みである。

SSH側のPHPStan終了コードは、個別に記録していない。

### 未検証の重要ケース

- 同時受信の競合と、重複抑止の永続化方式は、未検証である。
- DB書き込み途中の障害と、タイムアウト時の状態回復は、未検証である。
- 大容量本文の資源使用量と、長時間の負荷耐性は、未検証である。

## GitHub Issues

Codexは、GitHub App **LinksIssueBot**名義でIssueを作成した。

Codexは、本文・ラベル・状態をAPIから再取得して確認する。

Issue #8は、ユーザーによる削除済みである。

文面更新の対象は、残る11件である。

| 対象 | Issue | ラベル |
| --- | --- | --- |
| S1 TwitCastingの不正入力 | [#1](https://github.com/links1536/live-stream-db/issues/1) | bug |
| S2 Twitch challengeの検証順序 | [#2](https://github.com/links1536/live-stream-db/issues/2) | bug |
| S3 Twitchの日時検証 | [#3](https://github.com/links1536/live-stream-db/issues/3) | bug |
| S4 Twitchの重複処理 | [#4](https://github.com/links1536/live-stream-db/issues/4) | bug |
| S5 YouTubeの不正日時 | [#5](https://github.com/links1536/live-stream-db/issues/5) | bug |
| S6 libxmlの設定復元 | [#6](https://github.com/links1536/live-stream-db/issues/6) | bug |
| S7 YouTubeのlease上限 | [#7](https://github.com/links1536/live-stream-db/issues/7) | bug |
| B1既存Twitchテストの削除済みクラス参照 | [#9](https://github.com/links1536/live-stream-db/issues/9) | bug |
| B2既存永続化テストの削除済みテーブル参照 | [#10](https://github.com/links1536/live-stream-db/issues/10) | bug |
| B3既存PHPStanエラー | [#11](https://github.com/links1536/live-stream-db/issues/11) | enhancement |
| B4既存コーディング規約違反 | [#12](https://github.com/links1536/live-stream-db/issues/12) | enhancement |
