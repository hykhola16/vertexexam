# Part 12 — New API Contract

All admin routes below are under `/api/v1/admin`, require an active bearer `admin` token, rate limiting, and the indicated permission.

| Action | Endpoint | Permission |
|---|---|---|
| GET | `/me`, `/navigation` | active admin token |
| GET | `/dashboard` | dashboard.read |
| GET | `/operations/overview` | system.read |
| GET | `/roles`, `/staff` | staff.manage |
| POST | `/roles` | staff.manage |
| PUT | `/roles/{role}` | staff.manage; built-ins immutable |
| PUT | `/staff/{user}/roles` | staff.manage; requires reason; revokes sessions |
| GET | `/support/tickets`, `/support/tickets/{ticket}` | support.read |
| POST/PATCH | `/support/tickets`, `/support/tickets/{ticket}` | support.manage |
| GET | `/content`, `/content/{content}` | content.read |
| POST/PATCH | `/content`, `/content/{content}` | content.manage |
| POST | `/content/{content}/publish` | content.manage; expected_revision required |
| GET | `/notices` | communications.read |
| POST/PATCH | `/notices`, `/notices/{notice}` | communications.manage; **internal only** |

Student routes: `GET, POST /api/v1/student/support/tickets` (student identity + ownership, with active status and rate limiting).
Public route: `GET /api/v1/content/{slug}` (only latest valid immutable publication, no drafts).

Original Part 03–11 API endpoints remain intact. Disabled modules billing/GSM expose no fabricated payment endpoints in Part 12.
