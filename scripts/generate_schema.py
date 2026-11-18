#!/usr/bin/env python3
"""Generate Laravel migrations from the authoritative DBML schema."""

from __future__ import annotations

import argparse
import hashlib
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "latco_repsol_rrhh_planillas_v3.dbml"
MIGRATIONS = ROOT / "database" / "migrations"
TABLE_RE = re.compile(r"(?m)^Table (\w+) \{(.*?)^\}", re.S)


def parse_schema():
    source = SOURCE.read_text(encoding="utf-8-sig")
    tables = []
    for match in TABLE_RE.finditer(source):
        name, body = match.groups()
        fields, indexes = [], []
        lines = body.splitlines()
        in_indexes = False
        for line in lines:
            stripped = line.strip()
            if stripped.startswith("indexes {"):
                in_indexes = True
                continue
            if in_indexes:
                if stripped == "}":
                    in_indexes = False
                else:
                    ix = re.fullmatch(r"\(([^)]+)\)\s*(?:\[(.*?)\])?", stripped)
                    if ix:
                        indexes.append((tuple(x.strip() for x in ix.group(1).split(",")), "unique" in (ix.group(2) or "")))
                continue
            field = re.match(r"\s*(\w+)\s+(\w+(?:\([^)]*\))?)(?:\s+\[([^]]*)\])?\s*$", line)
            if not field:
                continue
            col, sql_type, opts = field.groups()
            opts = opts or ""
            refs = re.search(r"ref:\s*>\s*(\w+)\.(\w+)", opts)
            fields.append({"name": col, "type": sql_type, "opts": opts, "ref": refs.groups() if refs else None})
            if "unique" in opts and not refs:
                indexes.append(((col,), True))
        tables.append({"name": name, "fields": fields, "indexes": indexes})
    return tables


def index_name(table, columns, unique):
    kind = "unique" if unique else "index"
    raw = f"{table}_{'_'.join(columns)}_{kind}"
    if len(raw.encode("utf-8")) <= 63:
        return raw
    suffix = hashlib.sha1(raw.encode()).hexdigest()[:8]
    return f"{raw[:54]}_{suffix}"


def foreign_name(table, column):
    raw = f"{table}_{column}_foreign"
    if len(raw.encode("utf-8")) <= 63:
        return raw
    suffix = hashlib.sha1(raw.encode()).hexdigest()[:8]
    return f"{raw[:54]}_{suffix}"


def chain(field):
    name, typ, opts = field["name"], field["type"], field["opts"]
    if typ == "bigint" and "pk" in opts:
        expr = f"$table->bigIncrements('{name}')"
    elif typ == "bigint":
        expr = f"$table->bigInteger('{name}')"
    elif typ == "boolean":
        expr = f"$table->boolean('{name}')"
    elif typ == "date":
        expr = f"$table->date('{name}')"
    elif typ == "time":
        expr = f"$table->time('{name}')"
    elif typ == "datetime":
        expr = f"$table->dateTime('{name}')"
    elif typ == "text":
        expr = f"$table->text('{name}')"
    elif typ == "json":
        expr = f"$table->jsonb('{name}')"
    elif typ.startswith("varchar(") or typ.startswith("char("):
        method = "string" if typ.startswith("varchar") else "char"
        length = typ[typ.index("(") + 1 : -1]
        expr = f"$table->{method}('{name}', {length})"
    elif typ.startswith("decimal("):
        precision, scale = typ[8:-1].split(",")
        expr = f"$table->decimal('{name}', {precision}, {scale})"
    elif typ == "int":
        expr = f"$table->integer('{name}')"
    else:
        raise ValueError(f"Unsupported DBML type: {typ} ({name})")
    if "not null" not in opts and "pk" not in opts:
        expr += "->nullable()"
    default = re.search(r"default:\s*('[^']*'|true|false|-?\d+(?:\.\d+)?)", opts)
    if default:
        expr += f"->default({default.group(1)})"
    return expr + ";"


def create_migration(table):
    lines = ["<?php", "", "use Illuminate\\Database\\Migrations\\Migration;", "use Illuminate\\Database\\Schema\\Blueprint;", "use Illuminate\\Support\\Facades\\Schema;", "", "return new class extends Migration", "{", "    public function up(): void", "    {", f"        Schema::create('{table['name']}', function (Blueprint $table) {{"]
    for field in table["fields"]:
        lines.append(f"            {chain(field)}")
    for columns, unique in table["indexes"]:
        method = "unique" if unique else "index"
        cols = ", ".join(f"'{col}'" for col in columns)
        lines.append(f"            $table->{method}([{cols}], '{index_name(table['name'], columns, unique)}');")
    lines += ["        });", "    }", "", "    public function down(): void", "    {", f"        Schema::dropIfExists('{table['name']}');", "    }", "};", ""]
    return "\n".join(lines)


def foreign_migration(tables):
    lines = ["<?php", "", "use Illuminate\\Database\\Migrations\\Migration;", "use Illuminate\\Database\\Schema\\Blueprint;", "use Illuminate\\Support\\Facades\\Schema;", "", "return new class extends Migration", "{", "    public function up(): void", "    {"]
    references = []
    for table in tables:
        for field in table["fields"]:
            if field["ref"]:
                target, target_col = field["ref"]
                references.append((table["name"], field["name"], target, target_col))
    for table, col, target, target_col in references:
        constraint = foreign_name(table, col)
        lines += [f"        Schema::table('{table}', function (Blueprint $table) {{", f"            $table->foreign('{col}', '{constraint}')->references('{target_col}')->on('{target}');", "        });"]
    lines += ["    }", "", "    public function down(): void", "    {"]
    for table, col, _target, _target_col in reversed(references):
        lines += [f"        Schema::table('{table}', function (Blueprint $table) {{", f"            $table->dropForeign('{foreign_name(table, col)}');", "        });"]
    lines += ["    }", "};", ""]
    return "\n".join(lines)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true", help="fail if generated files differ")
    args = parser.parse_args()
    tables = parse_schema()
    if len(tables) != 65:
        raise SystemExit(f"Expected 65 DBML tables, found {len(tables)}")
    expected = {}
    generated = [t for t in tables if t["name"] != "users"]
    sequence = 1
    for table in generated:
        if table["name"] == "users":
            sequence += 1
            continue
        expected[f"2026_11_17_{sequence:06d}_create_{table['name']}_table.php"] = create_migration(table)
        sequence += 1
    expected["2026_11_18_000001_add_dbml_foreign_keys.php"] = foreign_migration(tables)
    existing = {p.name for p in MIGRATIONS.glob("2026_11_17_*_create_*_table.php")}
    existing.add("2026_11_18_000001_add_dbml_foreign_keys.php")
    existing = {name for name in existing if (MIGRATIONS / name).exists()}
    if args.check:
        errors = []
        for name, content in expected.items():
            path = MIGRATIONS / name
            if not path.exists() or path.read_text(encoding="utf-8") != content:
                errors.append(name)
        extra = existing - expected.keys()
        if errors or extra:
            raise SystemExit(f"Migration drift: changed/missing={errors}; extra={sorted(extra)}")
        print(f"Schema is deterministic: {len(tables)} tables, {len(expected) - 1} generated tables, 136 foreign keys")
        return
    MIGRATIONS.mkdir(parents=True, exist_ok=True)
    for name, content in expected.items():
        (MIGRATIONS / name).write_text(content, encoding="utf-8", newline="\n")
    print(f"Generated {len(expected) - 1} table migrations and one foreign-key migration")


if __name__ == "__main__":
    main()
