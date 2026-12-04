# Contributing to Vaarsa

Thank you for your interest in contributing! Please follow these guidelines.

## Getting Started

1. Fork the repository on GitHub
2. Clone your fork locally:
   ```bash
   git clone https://github.com/<your-username>/vaarsa.git
   cd vaarsa
   ```
3. Set up your local environment (see [README.md](README.md) → XAMPP Setup)
4. Import the staging schema: `database/schema/staging_schema_only.sql`
5. Copy `.env.example` to a private config file and fill in your local values (see README)

## Branching Strategy

| Branch | Purpose |
| ------ | ------- |
| `main` | Stable, deployable code |
| `feature/<name>` | New features |
| `fix/<name>` | Bug fixes |
| `hotfix/<name>` | Urgent production fixes |

## Making Changes

- **Never commit real credentials**, customer data, or production SQL exports.
- The `scratch/` directory is gitignored — use it freely for local debugging.
- Keep the existing PHP file structure (root compatibility stubs + `app/` logic).
- All SQL queries **must** use prepared statements.
- Run the test suite before submitting a PR:
  ```powershell
  C:\xampp\php\php.exe tests/run_all_tests.php
  ```
  All 13 suites must pass (100% pass rate).

## Code Style

- PHP: `declare(strict_types=1)` at the top of every PHP file.
- Use `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` for all output escaping.
- CSS: Follow BEM naming (`store-product-card__image`, etc.).
- JS: Vanilla ES6+. No jQuery. Use `escapeHtml()` for dynamic DOM insertion.

## Submitting a Pull Request

1. Ensure your branch is up to date with `main`.
2. Open a PR with a clear title and description of what changed and why.
3. Link any related issue.
4. A maintainer will review and merge or request changes.

## Reporting Bugs

Please open a GitHub Issue with:
- Steps to reproduce
- Expected vs. actual behaviour
- PHP version, XAMPP version, and OS

For **security vulnerabilities**, see [SECURITY.md](SECURITY.md) first.
