# API ベンチマーク

スケジュール API の 応答時間と、同時リクエスト数 1 の 処理件数を 測定する。

Cysharp の 構成に合わせ、測定プログラム、実行シェル、CI を 分離する。

| 配置 | 役割 | 参考 |
| --- | --- | --- |
| `sandbox/Benchmark/` | 測定プログラム、合成データ、専用コンテナ設定 | [ZLinq](https://github.com/Cysharp/ZLinq/tree/main/sandbox/Benchmark) |
| `.github/scripts/benchmark-*.sh` | サーバー起動、クライアント実行、終了処理 | [MagicOnion](https://github.com/Cysharp/MagicOnion/tree/main/.github/scripts) |
| `.github/workflows/benchmark.yaml` | 手動実行、結果表示、成果物保存、終了処理 | [ZLinq の ワークフロー](https://github.com/Cysharp/ZLinq/blob/main/.github/workflows/benchmark.yaml) |
| `tests/Unit/Benchmark/` | 設定、集計、応答検証の 単体テスト | 既存の テスト配置 |
| `tests/Integration/Benchmark/` | 起動競合、DB 保護、所有確認、失敗応答の 実行検証 | 既存の テスト配置 |

## 実行条件

- Bash、Git、tar と、Docker または Podman を 使用する。
- Docker／Podman の デーモンまたは接続先は、ベンチマーク用ホスト上で 使用する。
- Windows では、WSL または Git Bash から 実行する。
- 初回は コンテナイメージと Composer パッケージの 取得に ネットワーク接続を 使用する。
- PHP は `docker/php/Dockerfile` の バージョンを 使用する。
- Nginx と MariaDB は、既存の Compose と同じ `1.27-alpine`、`10.5` を 使用する。
- 新しい Composer パッケージは 追加しない。

## ローカル実行

リポジトリ直下で、次のコマンドを 実行する。

```bash
export BENCHMARK_RUN_ID=local
export BENCHMARK_ROWS=250
export BENCHMARK_ITERATIONS=200
export BENCHMARK_WARMUP=20

# Podman を 使用する場合だけ指定する。
# export BENCHMARK_ENGINE=podman

trap 'bash .github/scripts/benchmark-server-stop.sh' EXIT
bash .github/scripts/benchmark-server-run.sh
bash .github/scripts/benchmark-client-run.sh
```

個別に 終了する場合は、同じ `BENCHMARK_RUN_ID` と エンジンで 次のコマンドを 実行する。

```bash
bash .github/scripts/benchmark-server-stop.sh
```

終了処理は、実行 ID と 所有ラベルが 一致する コンテナとネットワークだけを 削除する。

DB は 新規コンテナの tmpfs に 作成し、終了時に 合成データを 破棄する。

既存の Compose 環境、DB ボリューム、ホストの PHP 設定は 使用しない。

ビルド対象は シェル内で 列挙し、`.env`、秘密鍵、キャッシュ、実データの seed ファイルを 含めない。

コンテナのポートは ホストへ 公開しない。

環境内のパスワードと API キーは 公開された合成値であり、実際の認証情報を 設定しない。

イメージのビルドキャッシュと 結果ファイルは 終了後も 残る。

## 設定

| 変数 | 既定値 | 範囲・用途 |
| --- | --- | --- |
| `BENCHMARK_ENGINE` | `docker` | `docker` または `podman` |
| `BENCHMARK_RUN_ID` | `local` | 小文字英数字・ハイフン、先頭は英数字、1-31 文字 |
| `BENCHMARK_ROWS` | `250` | 各データ種別の 件数、1-25000 |
| `BENCHMARK_SHARED_USER_IDS` | `0` | `1` は 複数プラットフォーム間で 同じユーザー ID を 使用する 不具合再現用データ |
| `BENCHMARK_ITERATIONS` | `200` | 各シナリオの 測定回数、1-100000 |
| `BENCHMARK_WARMUP` | `20` | 各シナリオの 事前実行回数、0-10000 |
| `BENCHMARK_RUNTIME_IMAGE` | 未指定 | 既存 Dockerfile から 作成した PHP イメージを 再利用する場合の イメージ名 |
| `BENCHMARK_COMMIT` | Git の HEAD | Git メタデータのない ソース展開先で 使用する リビジョン識別子 |

起動済みの実行 ID は 再利用できない。

終了後の再起動では、空の DB へ 同じ条件の 合成データを 投入する。

ソースを変更した場合は、サーバーを 再起動して イメージを 再ビルドする。

`BENCHMARK_RUNTIME_IMAGE` の 指定時は、PHP のバージョンと 拡張を 既存 Dockerfile に 合わせる。

## データと測定条件

20 人のタレントを 2 所属へ 交互に割り当て、各プラットフォームの ユーザーを 作成する。

通常の測定は、プラットフォームごとに 異なるユーザー ID を 使用する。

YouTube 動画、TwitCasting の 終了済み配信、Twitch の 終了済み配信とアーカイブを、それぞれ `BENCHMARK_ROWS` 件 作成する。

日時は データ投入時の UTC とし、スケジュールの 表示期間内に 入れる。

| シナリオ | エンドポイント | 期待件数 |
| --- | --- | --- |
| 全件 | `GET /api/schedules` | `4 * BENCHMARK_ROWS` |
| 所属別 | `GET /api/agencies/benchmark-even/schedules` | `4 * ceil(BENCHMARK_ROWS / 2)` |

クライアントは 専用ネットワーク上の 別コンテナから、HTTP/1.1 の接続を 再利用して 順番に リクエストする。

各応答の HTTP 200、JSON の構造、件数、ID の重複、所属別の所属を 検証する。

ウォームアップの失敗は 測定を 中断する。

測定中の失敗は 失敗件数へ 加算し、プロセスは 終了コード 1 を 返す。

応答本文と キーを含む URL は 成果物へ 記録しない。

Nginx のアクセスログは、ベンチマーク専用設定で 無効にする。

本体の Nginx 設定は 変更しない。

## 結果

結果は `sandbox/Benchmark/results/<実行ID>/result.json` へ 保存する。

同じ実行 ID の 次回測定は、結果ファイルを 置き換える。

起動確認用のリクエストは、測定結果へ 保存しない。

- コミット、クライアントとサーバーの PHP、cURL、DB バージョン、投入件数。
- シナリオごとの 成功件数、失敗件数、測定時間、成功リクエスト数/秒、応答バイト数。
- 成功応答の 最小、平均、p50、p95、p99、最大の 応答時間。

応答時間には cURL の `CURLINFO_TOTAL_TIME` を 使用し、JSON 検証時間を 含めない。

リクエスト数/秒は、検証時間を含む 全測定時間から 計算する。

パーセンタイルには nearest-rank 法を 使用する。

ウォームアップは 集計から 除外する。

同一ホストの クライアントとサーバーは CPU・メモリーを 共有する。

GitHub の 共有ランナー上の 結果は、性能保証や 最大同時接続数を 示さない。

比較時は データ件数、反復回数、ランナー、コンテナイメージを 揃え、複数回の 結果を 確認する。

外部 API の通信、Webhook、同時負荷、長時間稼働は、このベンチマークの 測定対象外とする。

## 既知の不具合の再現

[Issue #14](https://github.com/links1536/live-stream-db/issues/14) に、プラットフォーム間の ユーザー ID 衝突による Twitch 配信の 重複を 記録した。

再現時は、起動前に `BENCHMARK_SHARED_USER_IDS=1` を 指定する。

```bash
BENCHMARK_RUN_ID=collision BENCHMARK_SHARED_USER_IDS=1 \
    bash .github/scripts/benchmark-server-run.sh
```

現行の本体コードでは、起動後の応答検証が 失敗し、終了コード 1 を 返す。

失敗結果は `sandbox/Benchmark/results/collision/result.json` に 保存し、専用コンテナを 自動終了する。

件数と ID の重複の 検証条件は、通常の性能測定と 同じである。

本体コードの 不具合を 修正した場合は、同じ再現条件で 正しい件数を 確認する。

## CI

ベンチマーク関連ファイルを 変更する Pull Request で 自動実行する。

GitHub Actions の `Benchmark` を 手動実行する。

`rows`、`iterations`、`warmup` を 指定し、測定するブランチを 選ぶ。

ワークフローは シェル検証、環境起動、PHP 規約チェック、静的解析、単体テスト、失敗時の検証、測定を 順番に 実行する。

結果の表は Job summary へ、JSON は Actions artifact へ 保存する。

失敗時も 終了ステップを 実行する。

初回の `workflow_dispatch` は、ワークフローファイルが デフォルトブランチへ 取り込まれた後に 利用できる。

制約の詳細は [GitHub の 手動実行手順](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow) を 参照する。

ワークフローは リポジトリの 読み取り権限だけを 使用し、Issue・PR コメントを 作成しない。

## 単体テスト

```bash
docker compose exec -T php vendor/bin/phpunit --testsuite Unit --filter 'Tests\\Unit\\Benchmark'
docker compose exec -T php vendor/bin/phpcs sandbox/Benchmark tests/Unit/Benchmark
```

起動済みの ベンチマーク環境で、次のコマンドを 実行する。

```bash
bash tests/Integration/Benchmark/harness-test.sh
```

実行検証は、二重起動、専用 DB 以外への投入、既存データへの再投入、不正設定、所有ラベル不一致を 拒否することを 確認する。

ベンチマーク用 Nginx の 設定だけを 一時的に切り替え、HTTP 503 と 不正 JSON が 測定失敗になることも 確認する。

検証後は Nginx の設定を 復元する。
