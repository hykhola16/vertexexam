#!/usr/bin/env python3
"""Offline review-first export of old VertexExam JSONL data. Does NOT import/publish questions.

Input format: one {"entity": "taxonomy_questions"|"questions"|"question_options"|...,
"id": "...", "data": {...}} per line, as exported from the legacy database.
Output CSV is deliberately NOT directly importable until an editor verifies answers,
explanations, exam mapping and a complete subject/master/category/micro concept chain.
Store source and output OFF the public webroot and delete temp plaintext when finished.
"""
import argparse
import csv
import json
import os
from pathlib import Path

FIELDS = ["legacy_entity", "legacy_id", "review_status", "review_issues", "exam_code",
          "subject_code", "subject_name_en", "master_topic_code", "master_topic_name_en",
          "category_code", "category_name_en", "micro_concept_code", "micro_concept_name_en",
          "stem_en", "stem_hi", "explanation_en", "explanation_hi", "correct_label",
          "option_a_en", "option_b_en", "option_c_en", "option_d_en", "option_e_en",
          "option_a_hi", "option_b_hi", "option_c_hi", "option_d_hi", "option_e_hi",
          "effective_difficulty", "source_type", "year"]


def read_snapshot(path):
    groups = {}
    with path.open("r", encoding="utf-8") as stream:
        for number, text in enumerate(stream, 1):
            if not text.strip():
                continue
            value = json.loads(text)
            entity, ident, data = value.get("entity"), str(value.get("id", "")), value.get("data")
            if not isinstance(data, dict) or not ident or not isinstance(entity, str):
                raise ValueError(f"Malformed snapshot record at line {number}")
            if entity in {"questions", "question_options", "taxonomy_questions", "exams", "subjects",
                          "topics", "taxonomy_exams", "taxonomy_subjects", "taxonomy_master_topics",
                          "taxonomy_category_topics"}:
                groups.setdefault(entity, {})[ident] = data
    return groups


def ident(x):
    return str(x) if x is not None else ""


def text(x):
    return str(x).strip() if x is not None else ""


def create_review_rows(groups):
    options_by_question = {}
    for oid, item in groups.get("question_options", {}).items():
        options_by_question.setdefault(ident(item.get("question_id")), []).append((oid, item))
    for entity in ("taxonomy_questions", "questions"):
        for qid, q in groups.get(entity, {}).items():
            row = {key: "" for key in FIELDS}
            issues = ["EDITOR_MUST_VERIFY_SOURCE_AND_OFFICIAL_ANSWER", "MICRO_CONCEPT_REQUIRED"]
            row["legacy_entity"], row["legacy_id"] = entity, qid
            row["review_status"] = "NEEDS_EDITOR_REVIEW"
            row["source_type"] = "previous_year" if q.get("is_pyq") else "original"
            row["year"] = text(q.get("pyq_year"))
            difficulty = text(q.get("difficulty", "medium")).lower()
            row["effective_difficulty"] = difficulty if difficulty in ("easy", "medium", "hard") else "medium"
            payload = q.get("payload") or {}
            if isinstance(payload, str):
                try: payload = json.loads(payload)
                except (json.JSONDecodeError, TypeError): payload = {}
            if not isinstance(payload, dict): payload = {}
            original = text(q.get("question_text", ""))
            language = text(q.get("language", "")).lower()
            row["stem_hi" if language in ("hi", "hindi") else "stem_en"] = original
            row["stem_hi"] = text(payload.get("question_hi", payload.get("question_hindi", row["stem_hi"])))
            row["explanation_en"] = text(payload.get("explanation_en", q.get("explanation", payload.get("explanation"))))
            row["explanation_hi"] = text(payload.get("explanation_hi"))
            raw_options = payload.get("options")
            marked = []
            choices = []
            if entity == "questions":
                for oid, option in sorted(options_by_question.get(qid, []), key=lambda entry: (0, int(entry[0])) if entry[0].isdigit() else (1, entry[0])):
                    choices.append(text(option.get("option_text")))
                    if option.get("is_correct"): marked.append(len(choices) - 1)
            elif isinstance(raw_options, list):
                for option in raw_options:
                    if isinstance(option, dict):
                        choices.append(text(option.get("text", option.get("option_text", option.get("value")))))
                        if option.get("is_correct"): marked.append(len(choices) - 1)
                    else: choices.append(text(option))
            elif isinstance(raw_options, dict):
                choices = [text(raw_options.get(letter, raw_options.get(letter.lower()))) for letter in "ABCDE"]
                choices = [choice for choice in choices if choice]
            if len(choices) not in (4, 5): issues.append("OPTION_COUNT_REQUIRES_CORRECTION")
            if any(not item for item in choices): issues.append("EMPTY_OPTION_REQUIRES_CORRECTION")
            for index, option in enumerate(choices[:5]): row[f"option_{'abcde'[index]}_en"] = option
            raw_answer = text(payload.get("correct_option", payload.get("answer", payload.get("correct_answer")))).strip()
            answer = ""
            if len(marked) == 1: answer = "ABCDE"[marked[0]] if marked[0] < 5 else ""
            if raw_answer and raw_answer.upper() in "ABCDE" and len(raw_answer) == 1:
                if answer and answer != raw_answer.upper(): issues.append("AMBIGUOUS_ANSWER_KEY")
                else: answer = raw_answer.upper()
            elif raw_answer:
                matching = [i for i, option in enumerate(choices) if option.casefold() == raw_answer.casefold()]
                if len(matching) == 1 and not answer: answer = "ABCDE"[matching[0]]
                elif len(matching) != 1: issues.append("ANSWER_TEXT_NOT_UNIQUE_OR_UNMATCHED")
            if not answer: issues.append("ANSWER_MISSING")
            row["correct_label"] = answer
            if not row["explanation_en"] and not row["explanation_hi"]: issues.append("EXPLANATION_MISSING")
            if entity == "taxonomy_questions":
                category = groups.get("taxonomy_category_topics", {}).get(ident(q.get("taxonomy_category_topic_id")), {})
                master = groups.get("taxonomy_master_topics", {}).get(ident(category.get("taxonomy_master_topic_id")), {})
                subject = groups.get("taxonomy_subjects", {}).get(ident(master.get("taxonomy_subject_id")), {})
                exam = groups.get("taxonomy_exams", {}).get(ident(subject.get("taxonomy_exam_id")), {})
                for name, value in (("exam_code",exam.get("slug")),("subject_code",subject.get("slug")),
                                    ("subject_name_en",subject.get("name")),("master_topic_code",master.get("slug")),
                                    ("master_topic_name_en",master.get("name")),("category_code",category.get("slug")),
                                    ("category_name_en",category.get("name"))): row[name]=text(value)
            else:
                exam = groups.get("exams", {}).get(ident(q.get("exam_id")), {})
                subject = groups.get("subjects", {}).get(ident(q.get("subject_id")), {})
                row["exam_code"] = text(exam.get("slug"))
                row["subject_code"] = text(subject.get("slug"))
                row["subject_name_en"] = text(subject.get("name"))
                issues.append("OLD_TOPIC_PATH_NEEDS_MANUAL_MAPPING")
            row["review_issues"] = "; ".join(dict.fromkeys(issues))
            yield row


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot", type=Path)
    parser.add_argument("output_csv", type=Path)
    args = parser.parse_args()
    if args.output_csv.exists(): parser.error("Output file already exists; never overwrite a review export")
    if args.snapshot.resolve() == args.output_csv.resolve(): parser.error("Input and output must differ")
    groups = read_snapshot(args.snapshot)
    rows = list(create_review_rows(groups))
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL
    fd = os.open(args.output_csv, flags, 0o600)
    with os.fdopen(fd, "w", encoding="utf-8", newline="") as out:
        writer = csv.DictWriter(out, fieldnames=FIELDS)
        writer.writeheader();writer.writerows(rows)
    print(json.dumps({"rows_for_editor_review": len(rows), "output": str(args.output_csv),
                      "status": "NOT_APPROVED_NOT_IMPORTED", "reminder": "Verify and correct every row before central import"}))


if __name__ == "__main__":
    main()
