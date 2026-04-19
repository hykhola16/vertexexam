<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <title>Question Bank Export</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 24px; color: #0f172a; }
            h1 { margin: 0 0 8px; font-size: 24px; }
            p { margin: 0 0 18px; color: #475569; }
            table { width: 100%; border-collapse: collapse; font-size: 12px; }
            th, td { border: 1px solid #cbd5e1; padding: 8px; vertical-align: top; text-align: left; }
            th { background: #e2e8f0; }
        </style>
    </head>
    <body>
        <h1>Question Bank Export</h1>
        <p>Generated {{ $generatedAt->format('d M Y, h:i A') }}. Browser print ya Save as PDF se final PDF export nikala ja sakta hai.</p>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Question</th>
                    <th>Exam</th>
                    <th>Subject</th>
                    <th>Topic</th>
                    <th>Difficulty</th>
                    <th>Status</th>
                    <th>Usage</th>
                    <th>Attempts</th>
                    <th>Accuracy</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($questions as $question)
                    <tr>
                        <td>{{ $question->id }}</td>
                        <td>{{ $question->question_text }}</td>
                        <td>{{ $question->exam?->name }}</td>
                        <td>{{ $question->subject?->name }}</td>
                        <td>{{ $question->topic?->name }}</td>
                        <td>{{ ucfirst($question->difficulty) }}</td>
                        <td>{{ $question->is_active ? 'Active' : 'Inactive' }}</td>
                        <td>{{ $question->usage_count }}</td>
                        <td>{{ $question->attempt_count }}</td>
                        <td>{{ $question->accuracy_pct ?? 'N/A' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </body>
</html>
