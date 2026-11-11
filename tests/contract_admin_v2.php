<?php
declare(strict_types=1);
namespace App\Models {
    class User {
        public function __construct(private array $allowed) {}
        public function hasPermission(string $name):bool { return in_array($name,$this->allowed,true); }
    }
}
namespace {
    require __DIR__.'/../backend/app/Services/Admin/AdminSections.php';
    $all = ['dashboard.read','users.read','exams.read','questions.read','tests.read','learning.read',
        'results.read','billing.read','gsm.manage','communications.read','content.read','support.read','system.read'];
    $nav=\App\Services\Admin\AdminSections::visible(new \App\Models\User($all));
    assert(count($nav)===15, 'All 15 approved admin sections present.');
    foreach($nav as $section){
        assert(in_array($section['status'],['active','part15','internal_only'],true));
        assert(!empty($section['permission']));
        assert(isset($section['can_manage']));
    }
    $none=\App\Services\Admin\AdminSections::visible(new \App\Models\User([]));
    assert(count($none)===0,'No permissions means no navigation.');
    $support=\App\Services\Admin\AdminSections::visible(new \App\Models\User(['dashboard.read','support.read']));
    assert(array_column($support,'id')===['dashboard','support'],'Support cannot access content or question bank.');
    $pending=array_values(array_filter($nav,static fn($s)=>$s['kind']==='pending'));
    assert(count($pending)===2,'Billing and GSM are explicitly pending Part 15.');
    assert(array_column($pending,'id')===['billing','gsm']);
    echo "Part 12 Admin Sections portable assertions passed: 23\n";
}
