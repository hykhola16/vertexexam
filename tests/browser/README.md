# Part 07 browser interaction test

Run `python -m pip install playwright && python -m playwright install chromium` when Chromium is not installed. Then `python tests/browser/part07_player_interaction.py` from the project root. Uses explicitly mocked HTTP responses and a dummy token; no real student account or database is accessed. Tests Start, option E explicit skip, optimistic revision conflict, submit controls, wall-clock change protection, and responsive widths 320/360/390/768/1024/1440 CSS px. It is **not** a Laravel/MySQL integration test or Android pixel-diff verification.
