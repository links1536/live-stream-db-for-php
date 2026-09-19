import argparse
import sys
from collections import defaultdict
from pathlib import Path

from openpyxl import load_workbook


PLATFORM_IDS = {
	"YouTube": 1,
	"TwitCasting": 2,
	"Twitch": 3,
}


def parse_args() -> argparse.Namespace:
	parser = argparse.ArgumentParser(
		description="設定用ExcelをINSERT SQLへ変換します",
	)

	parser.add_argument(
		"input",
		type=Path,
		help="変換対象のExcelファイル",
	)

	parser.add_argument(
		"-o",
		"--output",
		type=Path,
		required=True,
		help="SQLの出力先ファイル",
	)

	return parser.parse_args()


def fail(message: str) -> None:
	print(
		f"エラー: {message}",
		file=sys.stderr,
	)
	sys.exit(1)


def sql_quote(value: str) -> str:
	escaped = (
		value
		.replace("\\", "\\\\")
		.replace("'", "''")
		.replace("\x00", "\\0")
	)

	return f"'{escaped}'"


def sql_value(
	value: str | int | None,
) -> str:
	if value is None:
		return "NULL"

	if isinstance(value, int):
		return str(value)

	return sql_quote(value)


def create_upsert(
	table: str,
	columns: list[str],
	rows: list[list[str | int | None]],
	update_columns: list[str],
) -> str:
	if not rows:
		return ""

	column_sql = ",\n\t".join(
		f"`{column}`"
		for column in columns
	)

	values_sql = ",\n".join(
		"\t("
		+ ", ".join(
			sql_value(value)
			for value in row
		)
		+ ")"
		for row in rows
	)

	update_sql = ",\n".join(
		f"\t`{column}` = new.`{column}`"
		for column in update_columns
	)

	return (
		f"INSERT INTO `{table}` (\n"
		f"\t{column_sql}\n"
		f") VALUES\n"
		f"{values_sql}\n"
		f"AS new\n"
		f"ON DUPLICATE KEY UPDATE\n"
		f"{update_sql};"
	)


def normalize_text(
	value,
) -> str | None:
	if value is None:
		return None

	if not isinstance(value, str):
		value = str(value)

	value = value.strip()

	if not value:
		return None

	return value


def find_header(
	sheet,
	required_headers: list[str],
) -> tuple[int, dict[str, int]]:
	max_search_row = min(
		sheet.max_row,
		20,
	)

	for row_number in range(
		1,
		max_search_row + 1,
	):
		header_map: dict[str, int] = {}

		for cell in sheet[row_number]:
			value = normalize_text(cell.value)

			if value is None:
				continue

			header_map[value] = cell.column

		if all(
			header in header_map
			for header in required_headers
		):
			return (
				row_number,
				header_map,
			)

	fail(
		f"シート「{sheet.title}」に必要な見出しがありません: "
		+ ", ".join(required_headers)
	)

	raise RuntimeError


def get_cell_text(
	sheet,
	row: int,
	column: int,
) -> str | None:
	return normalize_text(
		sheet.cell(
			row=row,
			column=column,
		).value
	)


def read_agencies(
	workbook,
) -> tuple[
	list[list[str]],
	dict[str, str],
]:
	sheet = workbook["事務所設定"]

	header_row, columns = find_header(
		sheet,
		[
			"事務所ID",
			"正式名称",
			"短縮名",
		],
	)

	rows: list[list[str]] = []
	formal_name_to_id: dict[str, str] = {}
	seen_ids: set[str] = set()

	for row_number in range(
		header_row + 1,
		sheet.max_row + 1,
	):
		agency_id = get_cell_text(
			sheet,
			row_number,
			columns["事務所ID"],
		)

		formal_name = get_cell_text(
			sheet,
			row_number,
			columns["正式名称"],
		)

		short_name = get_cell_text(
			sheet,
			row_number,
			columns["短縮名"],
		)

		if (
			agency_id is None
			and formal_name is None
			and short_name is None
		):
			continue

		if agency_id is None:
			fail(
				f"事務所設定 {row_number}行目: "
				"事務所IDがありません"
			)

		if formal_name is None:
			fail(
				f"事務所設定 {row_number}行目: "
				f"{agency_id} の正式名称がありません"
			)

		if short_name is None:
			fail(
				f"事務所設定 {row_number}行目: "
				f"{agency_id} の短縮名がありません"
			)

		if agency_id in seen_ids:
			fail(
				f"事務所設定 {row_number}行目: "
				f"事務所ID {agency_id} が重複しています"
			)

		if formal_name in formal_name_to_id:
			fail(
				f"事務所設定 {row_number}行目: "
				f"正式名称 {formal_name} が重複しています"
			)

		seen_ids.add(agency_id)
		formal_name_to_id[formal_name] = agency_id

		rows.append([
			agency_id,
			formal_name,
			short_name,
		])

	return (
		rows,
		formal_name_to_id,
	)


def read_talents(
	workbook,
	formal_name_to_id: dict[str, str],
) -> tuple[
	list[list[str | None]],
	list[list[str]],
	dict[str, str],
]:
	sheet = workbook["タレント設定"]

	header_row, columns = find_header(
		sheet,
		[
			"ID",
			"名前",
			"カラーコード",
			"事務所ID",
			"事務所",
		],
	)

	talent_rows: list[list[str | None]] = []
	agency_talent_rows: list[list[str]] = []
	selection_to_id: dict[str, str] = {}
	seen_ids: set[str] = set()

	for row_number in range(
		header_row + 1,
		sheet.max_row + 1,
	):
		talent_id = get_cell_text(
			sheet,
			row_number,
			columns["ID"],
		)

		name = get_cell_text(
			sheet,
			row_number,
			columns["名前"],
		)

		color_code = get_cell_text(
			sheet,
			row_number,
			columns["カラーコード"],
		)

		agency_name = get_cell_text(
			sheet,
			row_number,
			columns["事務所"],
		)

		if (
			talent_id is None
			and name is None
			and color_code is None
			and agency_name is None
		):
			continue

		if talent_id is None:
			fail(
				f"タレント設定 {row_number}行目: "
				"IDがありません"
			)

		if name is None:
			fail(
				f"タレント設定 {row_number}行目: "
				f"{talent_id} の名前がありません"
			)

		if talent_id in seen_ids:
			fail(
				f"タレント設定 {row_number}行目: "
				f"ID {talent_id} が重複しています"
			)

		seen_ids.add(talent_id)

		talent_rows.append([
			talent_id,
			name,
			color_code,
		])

		if agency_name is not None:
			agency_id = formal_name_to_id.get(
				agency_name
			)

			if agency_id is None:
				fail(
					f"タレント設定 {row_number}行目: "
					f"事務所 {agency_name} が"
					"事務所設定に存在しません"
				)

			agency_talent_rows.append([
				agency_id,
				talent_id,
			])

		selection = f"[{talent_id}]{name}"

		if selection in selection_to_id:
			fail(
				f"タレント設定 {row_number}行目: "
				f"選択用の値 {selection} が重複しています"
			)

		selection_to_id[selection] = talent_id

	return (
		talent_rows,
		agency_talent_rows,
		selection_to_id,
	)


def read_platform_display_ids(
	workbook,
	selection_to_id: dict[str, str],
) -> list[list[str | int]]:
	sheet = workbook["プラットフォーム設定"]

	header_row, columns = find_header(
		sheet,
		[
			"タレント名",
			"タレントID",
			"プラットフォーム",
			"プラットフォーム表示ID",
		],
	)

	rows: list[list[str | int]] = []
	serials: defaultdict[str, int] = defaultdict(int)

	seen_platform_display_ids: set[
		tuple[int, str]
	] = set()

	for row_number in range(
		header_row + 1,
		sheet.max_row + 1,
	):
		talent_selection = get_cell_text(
			sheet,
			row_number,
			columns["タレント名"],
		)

		platform_name = get_cell_text(
			sheet,
			row_number,
			columns["プラットフォーム"],
		)

		display_id = get_cell_text(
			sheet,
			row_number,
			columns["プラットフォーム表示ID"],
		)

		if (
			talent_selection is None
			and platform_name is None
			and display_id is None
		):
			continue

		if talent_selection is None:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				"タレント名がありません"
			)

		talent_id = selection_to_id.get(
			talent_selection
		)

		if talent_id is None:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				f"タレント {talent_selection} が"
				"タレント設定に存在しません"
			)

		if platform_name is None:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				"プラットフォームがありません"
			)

		platform_id = PLATFORM_IDS.get(
			platform_name
		)

		if platform_id is None:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				f"未対応のプラットフォームです: "
				f"{platform_name}"
			)

		if display_id is None:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				"プラットフォーム表示IDがありません"
			)

		unique_key = (
			platform_id,
			display_id,
		)

		if unique_key in seen_platform_display_ids:
			fail(
				f"プラットフォーム設定 {row_number}行目: "
				f"{platform_name} / {display_id} "
				"が重複しています"
			)

		seen_platform_display_ids.add(
			unique_key
		)

		serials[talent_id] += 1

		rows.append([
			talent_id,
			serials[talent_id],
			platform_id,
			display_id,
		])

	return rows


def create_sql(
	agency_rows: list[list[str]],
	talent_rows: list[list[str | None]],
	agency_talent_rows: list[list[str]],
	platform_display_id_rows: list[list[str | int]],
) -> str:
	sections = [
		"SET NAMES utf8mb4;",
		"START TRANSACTION;",
		create_upsert(
			"agencies",
			[
				"id",
				"name",
				"short_name",
			],
			agency_rows,
			[
				"name",
				"short_name",
			],
		),
		create_upsert(
			"talents",
			[
				"id",
				"name",
				"color_code",
			],
			talent_rows,
			[
				"name",
				"color_code",
			],
		),
		create_upsert(
			"agency_talents",
			[
				"agency_id",
				"talent_id",
			],
			agency_talent_rows,
			[
				"agency_id",
			],
		),
		create_upsert(
			"talent_platform_display_ids",
			[
				"talent_id",
				"serial",
				"platform_id",
				"display_id",
			],
			platform_display_id_rows,
			[
				"platform_id",
				"display_id",
			],
		),
		"COMMIT;",
	]

	return "\n\n".join(
		section
		for section in sections
		if section
	) + "\n"


def main() -> None:
	args = parse_args()

	if not args.input.is_file():
		fail(
			f"入力ファイルが存在しません: {args.input}"
		)

	if args.input.suffix.lower() != ".xlsx":
		fail(
			"入力ファイルは.xlsxを指定してください"
		)

	try:
		workbook = load_workbook(
			args.input,
			data_only=False,
		)
	except Exception as e:
		fail(
			f"Excelファイルの読み込みに失敗しました: {e}"
		)

	required_sheets = [
		"事務所設定",
		"タレント設定",
		"プラットフォーム設定",
	]

	for sheet_name in required_sheets:
		if sheet_name not in workbook.sheetnames:
			fail(
				f"必要なシートがありません: {sheet_name}"
			)

	print(
		"事務所設定を読み込んでいます",
		file=sys.stderr,
	)

	(
		agency_rows,
		formal_name_to_id,
	) = read_agencies(
		workbook
	)

	print(
		f"事務所: {len(agency_rows)}件",
		file=sys.stderr,
	)

	print(
		"タレント設定を読み込んでいます",
		file=sys.stderr,
	)

	(
		talent_rows,
		agency_talent_rows,
		selection_to_id,
	) = read_talents(
		workbook,
		formal_name_to_id,
	)

	print(
		f"タレント: {len(talent_rows)}件",
		file=sys.stderr,
	)

	print(
		f"事務所所属: {len(agency_talent_rows)}件",
		file=sys.stderr,
	)

	print(
		"プラットフォーム設定を読み込んでいます",
		file=sys.stderr,
	)

	platform_display_id_rows = read_platform_display_ids(
		workbook,
		selection_to_id,
	)

	print(
		f"プラットフォーム設定: "
		f"{len(platform_display_id_rows)}件",
		file=sys.stderr,
	)

	sql = create_sql(
		agency_rows,
		talent_rows,
		agency_talent_rows,
		platform_display_id_rows,
	)

	try:
		args.output.parent.mkdir(
			parents=True,
			exist_ok=True,
		)

		args.output.write_text(
			sql,
			encoding="utf-8",
		)
	except OSError as e:
		fail(
			f"SQLファイルの書き込みに失敗しました: {e}"
		)

	print(
		f"完了: {args.output}",
		file=sys.stderr,
	)


if __name__ == "__main__":
	main()
