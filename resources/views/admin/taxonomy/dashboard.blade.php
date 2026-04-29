<x-layouts.admin title="Taxonomy V2" eyebrow="Parallel Workspace" heading="New taxonomy tree" subheading="This workspace is intentionally separate from the live student logic while we build the new exam, subject, master topic, category topic, and question structure.">
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
        @foreach ($stats as $label => $value)
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ str_replace('_', ' ', $label) }}</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-5">
        @foreach ([
            ['route' => 'admin.taxonomy.exams.index', 'title' => 'Exams', 'copy' => 'Manage the separate exam list for the new hierarchy.'],
            ['route' => 'admin.taxonomy.subjects.index', 'title' => 'Subjects', 'copy' => 'Map each subject under its new exam tree.'],
            ['route' => 'admin.taxonomy.master-topics.index', 'title' => 'Master Topics', 'copy' => 'Define the parent topics for category tracking.'],
            ['route' => 'admin.taxonomy.categories.index', 'title' => 'Category Topics', 'copy' => 'Track category names and slugs without touching live weakness logic yet.'],
            ['route' => 'admin.taxonomy.questions.index', 'title' => 'Questions', 'copy' => 'Prepare the new question bucket for later import flow changes.'],
            ['route' => 'admin.taxonomy.mocks.index', 'title' => 'V2 Mock Builder', 'copy' => 'Prototype the new mock configuration flow without touching live mock logic.'],
            ['route' => 'admin.taxonomy.mocks.registry', 'title' => 'V2 Mock List', 'copy' => 'See prototype-only V2 mock blueprints with type-wise filtering.'],
        ] as $item)
            <a href="{{ route($item['route']) }}" class="admin-card block transition hover:-translate-y-0.5 hover:bg-white/10">
                <p class="text-sm font-semibold text-white">{{ $item['title'] }}</p>
                <p class="mt-2 text-sm text-slate-300">{{ $item['copy'] }}</p>
            </a>
        @endforeach
    </div>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-white">HSSC Group D -> Full category table</p>
                <p class="mt-1 text-sm text-slate-300">All extracted subjects, master topics, category topics, and category slugs now live only inside this separate taxonomy workspace.</p>
            </div>
            <a href="{{ route('admin.taxonomy.categories.index') }}" class="secondary-cta">Open Category Section</a>
        </div>

        <div class="mt-4 text-sm text-slate-300">
            Showing {{ $taxonomyCategories->firstItem() ?? 0 }}-{{ $taxonomyCategories->lastItem() ?? 0 }} of <span class="font-semibold text-white">{{ $taxonomyCategories->total() }}</span> categories.
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                        <th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Master Topic</th>
                        <th class="px-4 py-3">Category Topic</th>
                        <th class="px-4 py-3">Category Slug</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($taxonomyCategories as $category)
                        <tr>
                            <td class="px-4 py-3">{{ $category->masterTopic?->subject?->exam?->name }}</td>
                            <td class="px-4 py-3">{{ $category->masterTopic?->subject?->name }}</td>
                            <td class="px-4 py-3">{{ $category->masterTopic?->name }}</td>
                            <td class="px-4 py-3">{{ $category->name }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $category->slug }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-5">
            {{ $taxonomyCategories->links() }}
        </div>
    </section>
</x-layouts.admin>
