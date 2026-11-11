<?php
// Safe, website-only defaults. No published CMS snapshot means original HTML remains unchanged.
return [
  'homepage' => [
    'sections' => [
      ['id'=>'hero','visible'=>true,'title'=>'Sirf Practice nahi, Selection ki Smart Taiyari','description'=>'Mock Tests, Topic Practice, Weakness Analysis, Coverage Gap aur Smart Revision ke saath apni tayari ko banaiye focused.','cta_label'=>'Free Test Start Karein','cta_url'=>'/student#/register','image_url'=>'/assets/home/dashboard-reference.webp'],
      ['id'=>'exams','visible'=>true,'title'=>'Popular Exams','description'=>'Top competitive exams for Haryana & India, all in one place.','cta_label'=>'View All Exams','cta_url'=>'/exams','image_url'=>''],
      ['id'=>'features','visible'=>true,'title'=>'Smart Preparation System','description'=>'A complete, data-driven system to make your preparation more effective and result-oriented.','cta_label'=>'','cta_url'=>'','image_url'=>''],
      ['id'=>'why','visible'=>true,'title'=>'Why Vertex Exam?','description'=>'Focused preparation, clear analysis aur smarter study tools ke saath apni selection journey ko banaiye aur bhi strong.','cta_label'=>'','cta_url'=>'','image_url'=>''],
      ['id'=>'plans','visible'=>true,'title'=>'Free vs Premium','description'=>'Choose the plan that fits your preparation needs.','cta_label'=>'','cta_url'=>'','image_url'=>''],
      ['id'=>'gsm','visible'=>true,'title'=>'Gram Shiksha Mission','description'=>'Gaon tak gunvatta-purn digital shiksha pahunchane ki ek pahal.','cta_label'=>'Explore GSM','cta_url'=>'/gsm','image_url'=>''],
    ],
    'order'=>['hero','exams','features','why','plans','gsm'],
  ],
  'navigation'=>[
    ['id'=>'home','label'=>'Home','url'=>'/','visible'=>true],
    ['id'=>'exams','label'=>'Exams','url'=>'/exams','visible'=>true],
    ['id'=>'plans','label'=>'Plans','url'=>'/pricing','visible'=>true],
    ['id'=>'about','label'=>'About','url'=>'/about','visible'=>true],
    ['id'=>'gsm','label'=>'Gram Shiksha Mission','url'=>'/gsm','visible'=>true],
  ],
  'footer'=>[
    ['id'=>'platform','title'=>'Platform','links'=>[
      ['label'=>'Home','url'=>'/'],['label'=>'Features','url'=>'/features'],
      ['label'=>'Exams & Syllabus','url'=>'/exams'],['label'=>'Plans & Pricing','url'=>'/pricing'],
      ['label'=>'Student Login','url'=>'/student#/login'],['label'=>'Student Account','url'=>'/student#/register']]],
    ['id'=>'mission','title'=>'About & Mission','links'=>[
      ['label'=>'About Us','url'=>'/about'],['label'=>'Gram Shiksha Mission','url'=>'/gsm'],
      ['label'=>'GSM Registration','url'=>'/gsm/register'],['label'=>'Contact Us','url'=>'/contact']]],
    ['id'=>'support','title'=>'Support','links'=>[
      ['label'=>'Help / FAQ','url'=>'/help'],['label'=>'Report an Issue','url'=>'/contact#public-contact'],
      ['label'=>'Student Support','url'=>'/student#/support'],['label'=>'Grievance Redressal','url'=>'/grievance'],
      ['label'=>'Data Rights & Requests','url'=>'/data-rights']]],
    ['id'=>'legal','title'=>'Legal & Payments','links'=>[
      ['label'=>'Privacy Policy','url'=>'/privacy'],['label'=>'Terms & Conditions','url'=>'/terms'],
      ['label'=>'Refund Policy','url'=>'/refunds'],['label'=>'Cancellation Policy','url'=>'/cancellation'],
      ['label'=>'Digital Service Delivery','url'=>'/delivery']]],
  ],
  'banners'=>['max_visible'=>4,'items'=>[]],
  'pages'=>[
    ['slug'=>'about','enabled'=>false,'heading'=>'','intro'=>'','body'=>''],
    ['slug'=>'features','enabled'=>false,'heading'=>'','intro'=>'','body'=>''],
    ['slug'=>'help','enabled'=>false,'heading'=>'','intro'=>'','body'=>''],
  ],
  'faqs'=>[],
];
