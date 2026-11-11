<?php
declare(strict_types=1);
namespace {
    require __DIR__.'/../backend/app/Http/Controllers/Api/V1/Admin/StudentDirectoryController.php';
    $class=\App\Http\Controllers\Api\V1\Admin\StudentDirectoryController::class;
    assert($class::maskPhone('+919876543210')==='•••••••••3210');
    assert($class::maskPhone(null)===null);
    assert($class::maskEmail('learner@example.com')==='l***@example.com');
    assert($class::maskEmail(null)===null);
    $reflect=new \ReflectionMethod($class,'csvSafe');
    assert($reflect->invoke(null,'=1+1')==="'=1+1");
    assert($reflect->invoke(null,'+SUM(1)')==="'+SUM(1)");
    assert($reflect->invoke(null,'@example')==="'@example");
    assert($reflect->invoke(null,'Normal Student')==='Normal Student');
    echo "Student Directory portable safety contracts passed: masked PII, CSV injection defenses.\n";
}
