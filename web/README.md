# Web Folder — Part 13

- `index.html`: production public landing; 10 public pages total (see `docs/PART_13_WEBSITE_ARCHITECTURE.md`).
- `student.html`: student web application shell, source of all authorized student API flows.
- `admin.html`: inherited Part 12 staff console with new public contact inquiry inbox.
- `foundation-preview.html`: retained original Part 01 preview only; do not advertise as production homepage.
- `assets/`: CSS and JS (modular student API, private media, player), logo/icon.

For Laravel deployments, run `python3 scripts/sync_part13_web.py`; this copies these static HTML/JS/CSS assets under `backend/public`. Serve all from one HTTPS origin with `/api/v1`; do not leave `web/config.js` containing production secrets or payment keys.

Public legal pages are drafts, not legal advice and must be reviewed before publishing. Billing/GSM checkout is postponed to Part 15.

## Approved 25-Screen Visual Parity (Student Web)
Student UI uses `assets/student-parity.css`, plus compositional markup in `assets/student-app.js`. Screen PNGs in `assets/reference-screens` are design references, NOT embedded as page screenshots. Browser screenshots and acceptance tests should verify mobile/desktop interactive fidelity.
