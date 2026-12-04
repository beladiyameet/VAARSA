# Security Policy

## Supported Versions

| Version | Supported |
| ------- | --------- |
| Latest `main` branch | ✅ |

## Reporting a Vulnerability

If you discover a security vulnerability in Vaarsa, **please do not open a public GitHub issue.**

Instead, report it privately:

1. **Email**: reach out to the repository owner via GitHub's [private security advisory](https://docs.github.com/en/code-security/security-advisories/working-with-repository-security-advisories/creating-a-repository-security-advisory) feature, or email the project maintainer directly.
2. Include:
   - A clear description of the vulnerability
   - Steps to reproduce
   - Potential impact
   - Any suggested fix (optional)

You will receive a response within **72 hours**. We ask that you give us a reasonable amount of time to fix the issue before any public disclosure.

## Scope

The following are **in scope**:
- Authentication bypass
- SQL injection
- XSS / CSRF vulnerabilities
- Sensitive data exposure
- Privilege escalation (customer → admin)

The following are **out of scope**:
- Issues only reproducible on local development setups (e.g., XAMPP with no password on root)
- Rate-limiting bypass using unlimited bandwidth/IPs
- Missing security headers on localhost

## Security Design Notes

- All SQL queries use **prepared statements** (MySQLi parameterized).
- Passwords are hashed with **Argon2id** (bcrypt fallback where unavailable).
- Session tokens are rotated on login, registration, and sensitive account changes.
- CSRF tokens protect all state-changing POST routes.
- Email verification is required for new accounts and email changes.
- The `scratch/` directory and debug helpers are excluded from the repository via `.gitignore`.
- Database credentials are never stored in tracked files — see `.env.example`.
