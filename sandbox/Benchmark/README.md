# APIベンチマーク

スケジュールAPIの応答時間と、同時リクエスト数1の処理件数を測定する。

Cysharpの構成に合わせ、測定プログラム、実行シェル、CIを分離する。

| 配置 | 役割 | 参考 |
| --- | --- | --- |
| `sandbox/Benchmark/` | 測定プログラム、合成データ、専用コンテナ設定 | [ZLinq](https://github.com/Cysharp/ZLinq/tree/main/sandbox/Benchmark) |
| `.github/scripts/benchmark-*.sh` | サーバー起動、クライアント実行、終了処理 | [MagicOnion](https://github.com/Cysharp/MagicOnion/tree/main/.github/scripts) |
| `.github/workflows/benchmark.yaml` | 手動実行、結果表示、成果物保存、終了処理 | [ZLinqのワークフロー](https://github.com/Cysharp/ZLinq/blob/main/.github/workflows/benchmark.yaml) |
| `tests/Unit/Benchmark/` | 設定、集計、応答検証の単体テスト | 既存のテスト配置 |
| `tests/Integration/Benchmark/` | 起動競合、DB保護、所有確認、失敗応答の実行検証 | 既存のテスト配置 |

## 実行条件

- Bash、Git、tarと、DockerまたはPodmanを使用する。
- Docker／Podmanのデーモンまたは接続先は、ベンチマーク用ホスト上で使用する。
- Windowsでは、WSLまたはGit Bashから実行する。
- 初回はコンテナイメージとComposerパッケージの取得にネットワーク接続を使用する。
- PHPは`docker/php/Dockerfile`のバージョンを使用する。
- NginxとMariaDBは、既存のComposeと同じ`1.27-alpine`、`10.5`を使用する。
- 新しいComposerパッケージは追加しない。

## ローカル実行

リポジトリ直下で、次のコマンドを実行する。

```bash
export BENCHMARK_RUN_ID=local
export BENCHMARK_ROWS=250
export BENCHMARK_ITERATIONS=200
export BENCHMARK_WARMUP=20

# Podmanを使用する場合だけ指定する。
# export BENCHMARK_ENGINE=podman

trap 'bash .github/scripts/benchmark-server-stop.sh' EXIT
bash .github/scripts/benchmark-server-run.sh
bash .github/scripts/benchmark-client-run.sh
```

個別に終了する場合は、同じ`BENCHMARK_RUN_ID`とエンジンで次のコマンドを実行する。

```bash
bash .github/scripts/benchmark-server-stop.sh
```

終了処理は、実行IDと所有ラベルが一致するコンテナとネットワークだけを削除する。

DBは新規コンテナのtmpfsに作成し、終了時に合成データを破棄する。

既存のCompose環境、DBボリューム、ホストのPHP設定は使用しない。

ビルド対象はシェル内で列挙し、`.env`、秘密鍵、キャッシュ、実データのseedファイルを含めない。

コンテナのポートはホストへ公開しない。

環境内のパスワードとAPIキーは公開された合成値であり、実際の認証情報を設定しない。

イメージのビルドキャッシュと結果ファイルは終了後も残る。

## 設定

| 変数 | 既定値 | 範囲・用途 |
| --- | --- | --- |
| `BENCHMARK_ENGINE` | `docker` | `docker`または`podman` |
| `BENCHMARK_RUN_ID` | `local` | 小文字英数字・ハイフン、先頭は英数字、1-31文字 |
| `BENCHMARK_ROWS` | `250` | 各データ種別の件数、1-25000 |
| `BENCHMARK_SHARED_USER_IDS` | `0` | `1`は複数プラットフォーム間で同じユーザーIDを使用する不具合再現用データ |
| `BENCHMARK_ITERATIONS` | `200` | 各シナリオの測定回数、1-100000 |
| `BENCHMARK_WARMUP` | `20` | 各シナリオの事前実行回数、0-10000 |
| `BENCHMARK_RUNTIME_IMAGE` | 未指定 | 既存Dockerfileから作成したPHPイメージを再利用する場合のイメージ名 |
| `BENCHMARK_COMMIT` | GitのHEAD | Gitメタデータのないソース展開先で使用するリビジョン識別子 |

起動済みの実行IDは再利用できない。

終了後の再起動では、空のDBへ同じ条件の合成データを投入する。

ソースを変更した場合は、サーバーを再起動してイメージを再ビルドする。

`BENCHMARK_RUNTIME_IMAGE`の指定時は、PHPのバージョンと拡張を既存Dockerfileに合わせる。

## データと測定条件

20人のタレントを2所属へ交互に割り当て、各プラットフォームのユーザーを作成する。

通常の測定は、プラットフォームごとに異なるユーザーIDを使用する。

YouTube動画、TwitCastingの終了済み配信、Twitchの終了済み配信とアーカイブを、それぞれ`BENCHMARK_ROWS`件作成する。

日時はデータ投入時のUTCとし、スケジュールの表示期間内に入れる。

| シナリオ | エンドポイント | 期待件数 |
| --- | --- | --- |
| 全件 | `GET /api/schedules` | `4 * BENCHMARK_ROWS` |
| 所属別 | `GET /api/agencies/benchmark-even/schedules` | `4 * ceil(BENCHMARK_ROWS / 2)` |

クライアントは専用ネットワーク上の別コンテナから、HTTP/1.1の接続を再利用して順番にリクエストする。

各応答のHTTP 200、JSONの構造、件数、IDの重複、所属別の所属を検証する。

ウォームアップの失敗は測定を中断する。

測定中の失敗は失敗件数へ加算し、プロセスは終了コード1を返す。

応答本文とキーを含むURLは成果物へ記録しない。

Nginxのアクセスログは、ベンチマーク専用設定で無効にする。

本体のNginx設定は変更しない。

## 結果

結果は`sandbox/Benchmark/results/<実行ID>/result.json`へ保存する。

同じ実行IDの次回測定は、結果ファイルを置き換える。

起動確認用のリクエストは、測定結果へ保存しない。

- コミット、クライアントとサーバーのPHP、cURL、DBバージョン、投入件数。
- シナリオごとの成功件数、失敗件数、測定時間、成功リクエスト数/秒、応答バイト数。
- 成功応答の最小、平均、p50、p95、p99、最大の応答時間。

応答時間にはcURLの`CURLINFO_TOTAL_TIME`を使用し、JSON検証時間を含めない。

リクエスト数/秒は、検証時間を含む全測定時間から計算する。

パーセンタイルにはnearest-rank法を使用する。

ウォームアップは集計から除外する。

同一ホストのクライアントとサーバーはCPU・メモリーを共有する。

GitHubの共有ランナー上の結果は、性能保証や最大同時接続数を示さない。

比較時はデータ件数、反復回数、ランナー、コンテナイメージを揃え、複数回の結果を確認する。

外部APIの通信、Webhook、同時負荷、長時間稼働は、このベンチマークの測定対象外とする。

## 既知の不具合の再現

[Issue #14](https://github.com/links1536/live-stream-db/issues/14)に、プラットフォーム間のユーザーID衝突によるTwitch配信の重複を記録した。

再現時は、起動前に`BENCHMARK_SHARED_USER_IDS=1`を指定する。

```bash
BENCHMARK_RUN_ID=collision BENCHMARK_SHARED_USER_IDS=1 \
    bash .github/scripts/benchmark-server-run.sh
```

現行の本体コードでは、起動後の応答検証が失敗し、終了コード1を返す。

失敗結果は`sandbox/Benchmark/results/collision/result.json`に保存し、専用コンテナを自動終了する。

件数とIDの重複の検証条件は、通常の性能測定と同じである。

本体コードの不具合を修正した場合は、同じ再現条件で正しい件数を確認する。

## CI

ベンチマーク関連ファイルを変更するPull Requestで自動実行する。

GitHub Actionsの`Benchmark`を手動実行する。

`rows`、`iterations`、`warmup`を指定し、測定するブランチを選ぶ。

ワークフローはシェル検証、環境起動、PHP規約チェック、静的解析、単体テスト、失敗時の検証、測定を順番に実行する。

結果の表はJob summaryへ、JSONはActions artifactへ保存する。

失敗時も終了ステップを実行する。

初回の`workflow_dispatch`は、ワークフローファイルがデフォルトブランチへ取り込まれた後に利用できる。

制約の詳細は[GitHubの手動実行手順](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow)を参照する。

ワークフローはリポジトリの読み取り権限だけを使用し、Issue・PRコメントを作成しない。

## 単体テスト

```bash
docker compose exec -T php vendor/bin/phpunit --testsuite Unit --filter 'Tests\\Unit\\Benchmark'
docker compose exec -T php vendor/bin/phpcs sandbox/Benchmark tests/Unit/Benchmark
```

起動済みのベンチマーク環境で、次のコマンドを実行する。

```bash
bash tests/Integration/Benchmark/harness-test.sh
```

実行検証は、二重起動、専用DB以外への投入、既存データへの再投入、不正設定、所有ラベル不一致を拒否することを確認する。

ベンチマーク用Nginxの設定だけを一時的に切り替え、HTTP 503と不正JSONが測定失敗になることも確認する。

検証後はNginxの設定を復元する。
