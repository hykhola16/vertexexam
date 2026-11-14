<?php
declare(strict_types=1);
require __DIR__.'/../backend/app/Domain/Taxonomy/SyllabusRules.php';
use App\Domain\Taxonomy\SyllabusRules;
SyllabusRules::validateDifficulty(20,50,30,'Sample subject');
SyllabusRules::validateBpsGroup([2000,3000,5000],'Weightage');
$failed=0;
foreach([[30,50,20],[20,40,40],[20,50,29]] as $values) {
    try { SyllabusRules::validateDifficulty(...[...$values,'Sample subject']); }
    catch(DomainException $e) { $failed++; }
}
assert($failed===3,'All non-20/50/30 combinations must be rejected.');
echo "Exam/Syllabus fixed-difficulty and weightage contracts PASSED.\n";
