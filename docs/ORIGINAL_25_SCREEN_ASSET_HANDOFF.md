# Vertex Exam — Individual 25-Screen Reference Handoff

The 25 user-provided design PNGs are retained at `assets/reference-screens/screen01.png` to `screen25.png` with the exact byte-level SHA-256 hashes recorded in `assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json`.

**Clean Part 17 source intentionally excludes `assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip`.** The original archived copy is redundant; its historic name/hash are preserved as provenance metadata, not as a delivered file.

Verify with `python3 scripts/verify_screen_reference_zip.py`. Build real Compose UI elements rather than using these screenshots as static backgrounds. Verify visual parity, screen sizing, font scaling, navigation, backend behavior and device runtime separately. Images are reference assets, not proof of Android runtime readiness.
