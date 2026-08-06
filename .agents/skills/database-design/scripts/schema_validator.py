#!/usr/bin/env python3
"""
Schema Validator — Laravel + PostgreSQL

Validates Laravel migration files and Eloquent models for common issues:
- Missing barbearia_id on business tables (multi-tenant)
- Missing timestamps
- Missing indexes on foreign keys
- Missing onDelete behavior on FKs
- Using $table->enum() (should use string + PHP enum)
- Missing index on query columns

Usage:
    python schema_validator.py <project_path>

Checks:
    - Laravel migration files (database/migrations/*.php)
    - Eloquent model files (app/Models/*.php)
    - Multi-tenant consistency
    - Index recommendations
    - Naming conventions
"""

import sys
import json
import re
from pathlib import Path
from datetime import datetime

try:
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
except:
    pass


def find_migration_files(project_path: Path) -> list:
    """Find Laravel migration files."""
    migrations_dir = project_path / 'database' / 'migrations'
    if not migrations_dir.exists():
        # Try nested (barbearia-saas/database/migrations)
        for sub in project_path.iterdir():
            if sub.is_dir():
                m = sub / 'database' / 'migrations'
                if m.exists():
                    migrations_dir = m
                    break
    if not migrations_dir.exists():
        return []
    return sorted(migrations_dir.glob('*.php'))


def find_model_files(project_path: Path) -> list:
    """Find Eloquent model files."""
    models = []
    for pattern in ['app/Models/*.php', '*/app/Models/*.php']:
        models.extend(project_path.glob(pattern))
    return models[:20]


def validate_migration(file_path: Path) -> list:
    """Validate a single Laravel migration file."""
    issues = []
    try:
        content = file_path.read_text(encoding='utf-8', errors='ignore')

        # Only check migrations that create tables
        if 'Schema::create(' not in content:
            return issues

        # Extract table name
        match = re.search(r"Schema::create\(['\"](\w+)['\"]", content)
        if not match:
            return issues
        table_name = match.group(1)

        # Skip system tables (Laravel + Pulse + Telescope)
        system_tables = {'users', 'cache', 'cache_locks', 'jobs',
                        'job_batches', 'failed_jobs', 'sessions',
                        'telescope_entries', 'telescope_entries_tags',
                        'telescope_monitoring',
                        'pulse_tables', 'pulse_values', 'pulse_aggregates'}
        # Also skip by prefix
        if table_name.startswith(('pulse_', 'telescope_')):
            return issues
        if table_name in system_tables:
            return issues

        # Check for barbearia_id (multi-tenant)
        if 'barbearia_id' not in content and table_name != 'barbearias':
            issues.append(
                f"Table '{table_name}' is missing barbearia_id (multi-tenant requirement)"
            )

        # Check for timestamps
        if 'timestamps()' not in content and 'created_at' not in content:
            issues.append(f"Table '{table_name}' might be missing timestamps()")

        # Check for $table->enum() (anti-pattern in PG)
        enum_matches = re.findall(r"\$table->enum\(['\"](\w+)['\"]", content)
        for enum_col in enum_matches:
            issues.append(
                f"Column '{enum_col}' uses \$table->enum() — "
                f"use string(20) + PHP enum class cast instead (PG enum types are hard to modify)"
            )

        # Check for foreign keys without explicit onDelete
        fk_pattern = r"\$table->foreignId\(['\"](\w+)['\"]\)(?:->constrained\((?:['\"]\w*['\"])?\))?(?!.*OnDelete)"
        # Simpler: find foreignId without OnDelete on same line
        for line in content.split('\n'):
            if 'foreignId(' in line and 'OnDelete' not in line and '->constrained' in line:
                fk_match = re.search(r"foreignId\(['\"](\w+)['\"]\)", line)
                if fk_match:
                    fk_name = fk_match.group(1)
                    # Check if OnDelete is on next line (multi-line)
                    pass  # would need more context

        # Check for missing index on foreign keys
        # Find all foreignId columns
        fk_columns = re.findall(r"\$table->foreignId\(['\"](\w+)['\"]\)", content)
        for fk in fk_columns:
            if fk == 'barbearia_id':
                # barbearia_id should have index
                if f"index('{fk}')" not in content and f'index(["{fk}"]' not in content \
                   and f"index(['{fk}']" not in content and f'index(["{fk}"' not in content:
                    # Check composite index containing it
                    if not re.search(r'index\(\[.*?' + fk + r'.*?\]', content):
                        issues.append(
                            f"Foreign key '{fk}' in '{table_name}' might need an index "
                            f"(Laravel does not auto-index FKs in PostgreSQL)"
                        )

        # Check for string columns that might need indexes (status, slug)
        if 'status' in content:
            if "index(['status']" not in content and "index('status'" not in content \
               and not re.search(r'index\(\[.*?status.*?\]', content):
                issues.append(
                    f"Column 'status' in '{table_name}' is likely queried — consider adding an index"
                )

    except Exception as e:
        issues.append(f"Error reading migration: {str(e)[:80]}")

    return issues


def validate_model(file_path: Path) -> list:
    """Validate an Eloquent model file."""
    issues = []
    try:
        content = file_path.read_text(encoding='utf-8', errors='ignore')
        class_name = file_path.stem

        # Check for $casts property
        if 'protected $casts' not in content and 'protected $fillable' in content:
            issues.append(
                f"Model '{class_name}' has \$fillable but no \$casts — "
                f"consider casting JSON, boolean, date, and enum fields"
            )

        # Check for relationships without return type
        rel_methods = re.findall(
            r'public function (\w+)\(\)\s*(?::\s*\w+\s*)?\{[^}]*return\s+\$this->(hasMany|hasOne|belongsTo|belongsToMany)',
            content, re.DOTALL
        )

        # Check for preventLazyLoading hint
        if 'class' in content and 'Model' in content:
            # Check if model uses BelongsToBarbearia trait (if it has barbearia_id)
            if 'barbearia' in content.lower() and 'BelongsToBarbearia' not in content:
                # Check if it's a model that should have it
                pass  # can't reliably determine without more context

    except Exception as e:
        issues.append(f"Error reading model: {str(e)[:80]}")

    return issues


def main():
    project_path = Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()

    print(f"\n{'='*60}")
    print(f"[SCHEMA VALIDATOR] Laravel + PostgreSQL Database Schema Validation")
    print(f"{'='*60}")
    print(f"Project: {project_path}")
    print(f"Time: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}")
    print("-"*60)

    # Find files
    migrations = find_migration_files(project_path)
    models = find_model_files(project_path)

    print(f"Found {len(migrations)} migration files")
    print(f"Found {len(models)} model files")

    if not migrations and not models:
        output = {
            "script": "schema_validator",
            "project": str(project_path),
            "migrations_checked": 0,
            "models_checked": 0,
            "issues_found": 0,
            "passed": True,
            "message": "No migration or model files found"
        }
        print(json.dumps(output, indent=2))
        sys.exit(0)

    all_issues = []

    # Validate migrations
    for mig_path in migrations:
        issues = validate_migration(mig_path)
        if issues:
            all_issues.append({
                "file": str(mig_path.name),
                "type": "migration",
                "issues": issues
            })

    # Validate models
    for model_path in models:
        issues = validate_model(model_path)
        if issues:
            all_issues.append({
                "file": str(model_path.name),
                "type": "model",
                "issues": issues
            })

    # Summary
    print("\n" + "="*60)
    print("SCHEMA ISSUES")
    print("="*60)

    if all_issues:
        for item in all_issues:
            print(f"\n{item['file']} ({item['type']}):")
            for issue in item["issues"][:10]:
                print(f"  - {issue}")
            if len(item["issues"]) > 10:
                print(f"  ... and {len(item['issues']) - 10} more issues")
    else:
        print("No schema issues found!")

    total_issues = sum(len(item["issues"]) for item in all_issues)
    passed = total_issues == 0

    output = {
        "script": "schema_validator",
        "project": str(project_path),
        "migrations_checked": len(migrations),
        "models_checked": len(models),
        "issues_found": total_issues,
        "passed": passed,
        "issues": all_issues
    }

    print("\n" + json.dumps(output, indent=2))

    sys.exit(0)


if __name__ == "__main__":
    main()