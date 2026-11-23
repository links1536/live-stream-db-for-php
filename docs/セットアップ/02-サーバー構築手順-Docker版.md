# サーバー構築手順（Docker版）

[01-セットアップ](01-セットアップ.md)のDocker Compose用の構築手順。直接インストールする場合は、同じ段階の[02-サーバー構築手順-直接インストール版](02-サーバー構築手順-直接インストール版.md)を参照する。両方の構築手順を順番に実行する必要はない。

既存の[docker-compose.yaml](../../docker-compose.yaml)はNginx、PHP-FPM、MariaDBを起動する構成。以下はリポジトリ直下で実行する。Docker EngineとComposeプラグインは導入済みとする。外部サービス側のアプリ登録や管理画面の操作は扱わない。

## 1. ソースと設定の準備

稼働させるリリースまたはコミットのソースを配置し、`.env.template`を`.env`にコピーする。既存の`.env`は上書きしない。

主なCompose用の設定は次のとおり。秘密値はエディター等で設定し、Gitや検証ログへ出力しない。

```dotenv
DB_HOST=mysql
DB_DATABASE=live_stream_db
DB_USER=app
DB_PASSWORD=<アプリ用パスワード>
DB_ROOT_PASSWORD=<DB管理者用パスワード>
DB_PORT=3306
API_ACCESS_KEY=<十分に長いランダムなキー>
LOG_LEVEL=info
CORS_ALLOWED_ORIGINS=https://frontend.example.com
```

Composeは`DB_DATABASE`をPHPコンテナの`DB_NAME`に変換する。PHPからDBへの接続ポートは常に内部の`3306`で、`.env`の`DB_PORT`はホストへ公開するポート。既存のDBサービスと競合する場合はホスト側ポートを変更する。

外部サービスの値も、起動前に[03-外部サービス認証・Webhook設定](03-外部サービス認証・Webhook設定.md)に従って設定する。テンプレートのYouTube Hub URLは開発用なので本番用へ変更する。

## 2. 起動と依存関係の導入

```sh
docker compose up -d --build
docker compose ps
docker compose exec -T php composer install --no-dev --prefer-dist --optimize-autoloader
docker compose exec -T php composer check-platform-reqs --no-dev
```

MariaDBがhealthyになり、各コンテナが稼働していることを確認する。起動に失敗したら`docker compose logs --tail=100 mysql php nginx`で確認する。実際の秘密値を含むログは共有しない。

ソースと`vendor`はホストからマウントされる。PHPコンテナが作成したファイルの所有者と、ホスト側の更新ユーザーの権限を確認する。

## 3. DBと初期データ

新規ボリュームの初回起動時に`database/migrations`がMariaDBの初期化処理で適用される。現在の構成では`99_create_test_database.sh`によって別のテストDBも作成される。

既存ボリュームには初期化SQLは再適用されない。`.env`のDB名・パスワードを変えても既存DBのアカウントが自動更新されるわけではない。未適用SQLがある場合はバックアップと適用記録を確認して個別に適用する。再初期化のためにボリュームを削除しない。

[01-セットアップ](01-セットアップ.md)の「初期データ」と[手動実行](../運用/手動実行.md)に従って`database/seeds/masterdata.sql`を生成・確認する。Linuxシェルでの初回投入例は次のとおり。パスワードはコンテナ内の環境変数を参照する。

```sh
docker compose exec -T mysql sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --default-character-set=utf8mb4 -u"$MARIADB_USER" "$MARIADB_DATABASE"' < database/seeds/masterdata.sql
```

Windows PowerShellの投入例は[手動実行](../運用/手動実行.md)を参照する。サンプルのSQLを本番用としてそのまま投入しない。

## 4. 公開とログ

既存ComposeはNginxのHTTPをホストの`4865`、MariaDBを`DB_PORT`に公開する。公開先インターフェースを限定していないため、本番ではホストのファイアウォールやComposeの配置先設定で到達範囲を制限し、DBをインターネットへ公開しない。

Nginxの公開ルートは`/var/www/html/public`。証明書やHTTPS終端は既存Composeに含まれないため、別途リバースプロキシ等で有効な証明書を設定し、公開HTTPSホストから`4865`へ転送する。Webhookは最終的なHTTPS URLに直接到達できるようにする。クエリ、リクエスト本文、署名ヘッダーを維持する。

```sh
curl -i http://127.0.0.1:4865/api/schedules
docker compose logs --tail=100 php nginx
```

キーなしのAPIは`404`と`{"error":"Not Found"}`が期待値。公開HTTPS URLでも同じ確認を行い、続いて安全なAPIクライアントから`POST`でボディに正しい`key`を指定して`200`のJSONを確認する。

ログの保存期間とローテーションはDockerのログ設定・ホスト側の運用で管理する。アクセスログには監査用のクエリが含まれるため、閲覧権限を制限する。

## 5. 初回取得と定期実行

[03-外部サービス認証・Webhook設定](03-外部サービス認証・Webhook設定.md)に従い、ユーザー情報、購読、動画情報の順に確認する。コマンドの先頭は以下の形式とする。

```sh
docker compose exec -T php php bin/console youtube:platform-users:update
```

利用しないサービスがある場合は`all:*`を避け、個別コマンドを使う。購読検証と実際の通知受信・DB反映を確認してから定期実行を登録する。

cronはDocker Composeを実行できるホスト側ユーザーで登録する。ユーザー用crontabの例：

```cron
PATH=/usr/local/bin:/usr/bin:/bin
1-14,16-29,31-44,46-59 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent
15,30,45 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent --group=normal
0 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent --group=normal --group=slow
```

`/path/to/project`を絶対パスへ変更し、`docker`がPATH上にあることを確認する。他のサービスの動画更新、ユーザー情報更新、購読更新、期限切れ削除も利用範囲に合わせて登録する。頻度例は[直接インストール版](02-サーバー構築手順-直接インストール版.md)の9節を参照し、実行部分を`docker compose exec -T php php bin/console ...`に置き換える。直接インストール版の`www-data`ユーザー列はユーザー用crontabに含めない。

cronの出力保存先を公開領域外に用意し、実行ユーザーの書き込み権限を確認して標準出力・標準エラーを保存する。Docker操作権限とコンテナ内の実行権限は別なので、直接インストール版のcronをそのまま流用しない。

## 6. 完了確認と設定変更

[01-セットアップ](01-セットアップ.md)の完了チェックを行う。PHP・Composerのチェックはコンテナ内で行い、ログ・実行ユーザー・パスは本書の構成に読み替える。

Composeが渡す環境変数を変更した場合は、処理中のジョブが終了してから`docker compose up -d --force-recreate php`で反映する。再作成中はHTTPリクエストやジョブへ影響する。`docker compose down -v`はDBを消すため実行しない。

本書は既存のCompose設定との照合に基づく。文書作成時にコンテナ起動・外部サービスとの実通信は実施していない。
