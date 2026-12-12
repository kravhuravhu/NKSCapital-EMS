#!/usr/bin/env python3
"""
Turns a phpMyAdmin / mysqldump export into a SCHEMA-ONLY file for the test database.

    python3 tests/database/strip-data.py path/to/full-dump.sql > tests/database/schema.sql

Every INSERT statement is dropped, so no real rows, password hashes or 2FA secrets end up
in the output. It only reads the dump you give it and never connects to any database.
"""
import re
import sys

if len(sys.argv) != 2:
    sys.exit("usage: strip-data.py <dump.sql>")

out, skipping = [], False

with open(sys.argv[1], encoding="utf-8", errors="replace") as fh:
    for line in fh:
        if skipping:
            # A row line ends with "),"; the last row of the INSERT ends with ");"
            if line.rstrip().endswith(");"):
                skipping = False
            continue

        if re.match(r"^\s*INSERT\s+INTO\s", line, re.I):
            if not line.rstrip().endswith(");"):
                skipping = True
            continue

        out.append(line)

sql = "".join(out)

# phpMyAdmin comments that name the source database are noise in a test schema
sql = re.sub(r"^-- Database: .*\n", "", sql, flags=re.M)

sys.stdout.write(sql)
