# Vertex Exam — Branding Standardization (Parts 01–15)

**Official public-facing product name:** Vertex Exam

This change replaces the obsolete product-facing version suffix and normalizes the displayed name across Website, Student Web, Admin and Android screens, metadata, Laravel email sender defaults, and one approved web wordmark. Backend public HTML/JS/image copies are synchronized with the web source.

**DO NOT REPLACE:** Android applicationId/namespace `in.vertexexam.app`, domain `vertexexam.in`, CSS selectors, PHP classes, route names, database identifiers, dependency versions, `versionCode`, or semantic `versionName = 2.0.15`. The latter is technical release numbering, NOT product branding. Changing package IDs breaks app updates and payment verification.

**Historical design references:** The original 25 PNG screenshots and their 25-image reference archive retain unaltered pixels for provenance and hash continuity; some of them show the outdated badge inside the screenshot. These are **not active app images** and should not be used as a current promotional banner. The archive filename is renamed for project consistency, archive content SHA-256 is unchanged.

**Verification:** 231 Python source/portable tests passed; 323 PHP syntax files passed; 36 JS syntax files passed. Current production/provider/Android Gradle runtime tests were NOT run.

**Scope:** Branding update only. No change to question bank, billing, API or data logic.
