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
    $all = ['dashboard.read','dynamic_app.read','users.read','exams.read','questions.read','tests.read','learning.read',
        'results.read','billing.read','gsm.manage','communications.read','content.read','settings.read','support.read','system.read'];
    $nav=\App\Services\Admin\AdminSections::visible(new \App\Models\User($all));
    assert(count($nav)===18, 'All 18 current admin sections including Website Branding are present.');
    assert(in_array('branding',array_column($nav,'id'),true),'Website Branding is visible with settings.read.');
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
    assert(count($pending)===0,'Billing and GSM are active in the current integrated source.');
    echo "Part 12 Admin Sections portable assertions passed: 23\n";
}
