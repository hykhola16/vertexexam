<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomeExamCategory;
use App\Models\TaxonomyExam;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HomeExamCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $categories = HomeExamCategory::query()
            ->with('exam')
            ->orderByRaw("CASE state WHEN 'current' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->latest('id')
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));

        $exams = TaxonomyExam::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_active']);

        $editingCategory = $request->filled('edit')
            ? HomeExamCategory::query()->with('exam')->find($request->integer('edit'))
            : null;

        return view('admin.exam-categories.index', [
            'categories' => $categories,
            'editingCategory' => $editingCategory,
            'exams' => $exams,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCategory($request);
        $linkedExamId = filled($data['taxonomy_exam_id'] ?? null) ? (int) $data['taxonomy_exam_id'] : null;
        $state = (string) $data['state'];

        $category = HomeExamCategory::query()->create([
            'name' => $data['name'],
            'subtitle' => ($data['subtitle'] ?? null) ?: null,
            'state' => $state,
            'taxonomy_exam_id' => $linkedExamId,
        ]);

        if (($data['logo_image'] ?? null) instanceof UploadedFile) {
            $category->update([
                'logo_path' => $this->storeCategoryLogo($category, $data['logo_image']),
            ]);
        }

        return redirect()->route('admin.exam-categories.index')->with('status', 'Exam category card created.');
    }

    public function update(Request $request, HomeExamCategory $homeExamCategory): RedirectResponse
    {
        $data = $this->validateCategory($request);
        $linkedExamId = filled($data['taxonomy_exam_id'] ?? null) ? (int) $data['taxonomy_exam_id'] : null;
        $state = (string) $data['state'];

        $homeExamCategory->update([
            'name' => $data['name'],
            'subtitle' => ($data['subtitle'] ?? null) ?: null,
            'state' => $state,
            'taxonomy_exam_id' => $linkedExamId,
        ]);

        if (($data['logo_image'] ?? null) instanceof UploadedFile) {
            $this->deleteCategoryLogo($homeExamCategory->logo_path);
            $homeExamCategory->update([
                'logo_path' => $this->storeCategoryLogo($homeExamCategory->fresh(), $data['logo_image']),
            ]);
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteCategoryLogo($homeExamCategory->logo_path);
            $homeExamCategory->update([
                'logo_path' => null,
            ]);
        }

        return redirect()->route('admin.exam-categories.index')->with('status', 'Exam category card updated.');
    }

    public function destroy(HomeExamCategory $homeExamCategory): RedirectResponse
    {
        $this->deleteCategoryLogo($homeExamCategory->logo_path);
        $homeExamCategory->delete();

        return redirect()->route('admin.exam-categories.index')->with('status', 'Exam category card deleted.');
    }

    protected function validateCategory(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'state' => ['required', Rule::in(['current', 'active', 'coming'])],
            'taxonomy_exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'logo_image' => ['nullable', 'file', 'mimetypes:image/png,image/webp', 'extensions:png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);
    }

    protected function storeCategoryLogo(HomeExamCategory $category, UploadedFile $file): string
    {
        $imageInfo = @getimagesize($file->getRealPath() ?: '');
        $imageType = (int) ($imageInfo[2] ?? 0);
        $extension = match ($imageType) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($extension === null) {
            throw ValidationException::withMessages([
                'logo_image' => 'Upload a valid PNG or WebP image.',
            ]);
        }

        $slug = Str::slug($category->name) ?: 'exam-category';
        $filename = sprintf(
            'exam-category-%d-%s-%s.%s',
            (int) $category->id,
            $slug,
            Str::lower((string) Str::uuid()),
            $extension
        );

        return $file->storeAs('exam-category-logos', $filename, 'public');
    }

    protected function deleteCategoryLogo(?string $path): void
    {
        if (! filled($path)) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
