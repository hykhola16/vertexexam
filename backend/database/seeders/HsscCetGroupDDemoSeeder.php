<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\ExamCategoryTopic;
use App\Models\ExamMasterTopic;
use App\Models\ExamMicroConcept;
use App\Models\ExamSubject;
use App\Models\User;
use App\Services\Taxonomy\SyllabusPublisher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Local QA syllabus only. This is deliberately labelled as demo data and must
 * not be presented as an official HSSC notification or authoritative syllabus.
 */
final class HsscCetGroupDDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The HSSC CET Group D demo seeder is restricted to local/testing environments.');
        }

        $actor = User::where('email', 'admin@vertexexam.local')->first() ?? User::orderBy('id')->first();
        if (! $actor) {
            throw new RuntimeException('Create the local admin user before seeding the demo exam.');
        }

        $exam = DB::transaction(function (): Exam {
            $exam = Exam::firstOrNew(['slug' => 'hssc-cet-group-d-demo']);
            $exam->fill([
                'name_en' => 'HSSC CET Group D (Demo)',
                'name_hi' => 'एचएसएससी सीईटी ग्रुप डी (डेमो)',
                'description_en' => 'Local QA exam with representative Haryana CET Group D topics. Demo data only; not an official notification or syllabus.',
                'description_hi' => 'लोकल परीक्षण के लिए हरियाणा सीईटी ग्रुप डी के प्रतिनिधि विषय। यह केवल डेमो डेटा है, आधिकारिक अधिसूचना या पाठ्यक्रम नहीं।',
                'scope' => 'state',
                'state_code' => 'HR',
                'sort_order' => 10,
            ]);
            if (! $exam->exists) {
                $exam->status = 'draft';
            }
            $exam->save();

            foreach ($this->subjects() as $subjectOrder => $subjectData) {
                $masters = $subjectData['masters'];
                unset($subjectData['masters']);
                $subject = ExamSubject::updateOrCreate(
                    ['exam_id' => $exam->id, 'code' => $subjectData['code']],
                    $subjectData + ['sort_order' => $subjectOrder + 1, 'is_active' => true]
                );

                foreach ($this->withWeights($masters) as $masterOrder => $masterData) {
                    $categories = $masterData['categories'];
                    unset($masterData['categories']);
                    $master = ExamMasterTopic::updateOrCreate(
                        ['exam_id' => $exam->id, 'exam_subject_id' => $subject->id, 'code' => $masterData['code']],
                        $masterData + ['sort_order' => $masterOrder + 1, 'is_active' => true]
                    );

                    foreach ($this->withWeights($categories) as $categoryOrder => $categoryData) {
                        $category = ExamCategoryTopic::updateOrCreate(
                            [
                                'exam_id' => $exam->id,
                                'exam_subject_id' => $subject->id,
                                'master_topic_id' => $master->id,
                                'code' => $categoryData['code'],
                            ],
                            $categoryData + ['sort_order' => $categoryOrder + 1, 'is_active' => true]
                        );

                        ExamMicroConcept::updateOrCreate(
                            [
                                'exam_id' => $exam->id,
                                'exam_subject_id' => $subject->id,
                                'category_topic_id' => $category->id,
                                'code' => $categoryData['code'].'-core',
                            ],
                            [
                                'name_en' => $categoryData['name_en'].' - Core Concepts',
                                'name_hi' => $categoryData['name_hi'].' - मूल अवधारणाएँ',
                                'weight_bps' => 10000,
                                'sort_order' => 1,
                                'is_active' => true,
                            ]
                        );
                    }
                }
            }

            return $exam->fresh();
        }, 3);

        app(SyllabusPublisher::class)->publish($exam, (int) $actor->id, (int) $exam->revision);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function withWeights(array $rows): array
    {
        $count = count($rows);
        $base = intdiv(10000, $count);
        $remainder = 10000 - ($base * $count);
        foreach ($rows as $index => &$row) {
            $row['weight_bps'] = $base + ($index < $remainder ? 1 : 0);
        }
        unset($row);
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function subjects(): array
    {
        return [
            $this->subject('haryana-gk', 'Haryana General Knowledge', 'हरियाणा सामान्य ज्ञान', 2500, 55, 35, 10, [
                $this->master('history-culture', 'History and Culture', 'इतिहास और संस्कृति', [
                    $this->topic('ancient-haryana', 'Ancient Haryana and Archaeology', 'प्राचीन हरियाणा और पुरातत्व'),
                    $this->topic('medieval-modern-history', 'Medieval and Modern Haryana', 'मध्यकालीन और आधुनिक हरियाणा'),
                    $this->topic('freedom-movement', 'Freedom Movement in Haryana', 'हरियाणा में स्वतंत्रता आंदोलन'),
                    $this->topic('fairs-festivals-folk', 'Fairs, Festivals, Folk Arts and Traditions', 'मेले, त्योहार, लोककला और परंपराएँ'),
                ]),
                $this->master('haryana-geography', 'Haryana Geography', 'हरियाणा भूगोल', [
                    $this->topic('districts-divisions', 'Districts, Divisions and Boundaries', 'जिले, मंडल और सीमाएँ'),
                    $this->topic('rivers-canals', 'Rivers, Canals and Water Resources', 'नदियाँ, नहरें और जल संसाधन'),
                    $this->topic('climate-soil', 'Climate, Soil and Natural Vegetation', 'जलवायु, मिट्टी और प्राकृतिक वनस्पति'),
                    $this->topic('agriculture-resources', 'Agriculture, Crops and Natural Resources', 'कृषि, फसलें और प्राकृतिक संसाधन'),
                ]),
                $this->master('haryana-polity-economy', 'Polity and Economy of Haryana', 'हरियाणा की राजनीति और अर्थव्यवस्था', [
                    $this->topic('state-administration', 'State Administration and Constitutional Offices', 'राज्य प्रशासन और संवैधानिक पद'),
                    $this->topic('local-government', 'Panchayati Raj and Urban Local Bodies', 'पंचायती राज और शहरी स्थानीय निकाय'),
                    $this->topic('economy-industry', 'Economy, Industry and Infrastructure', 'अर्थव्यवस्था, उद्योग और आधारभूत संरचना'),
                    $this->topic('welfare-schemes', 'State Welfare Schemes and Institutions', 'राज्य कल्याण योजनाएँ और संस्थान'),
                ]),
                $this->master('haryana-current', 'Haryana Current Affairs', 'हरियाणा समसामयिकी', [
                    $this->topic('sports-awards', 'Sports, Players and Awards', 'खेल, खिलाड़ी और पुरस्कार'),
                    $this->topic('important-personalities', 'Important Personalities', 'महत्वपूर्ण व्यक्तित्व'),
                    $this->topic('recent-developments', 'Recent State Developments', 'राज्य की हाल की घटनाएँ'),
                    $this->topic('places-institutions', 'Important Places and Institutions', 'महत्वपूर्ण स्थान और संस्थान'),
                ]),
            ]),
            $this->subject('general-awareness', 'General Awareness', 'सामान्य जागरूकता', 1500, 45, 40, 15, [
                $this->master('indian-history', 'Indian History', 'भारतीय इतिहास', [
                    $this->topic('ancient-india', 'Ancient India', 'प्राचीन भारत'),
                    $this->topic('medieval-india', 'Medieval India', 'मध्यकालीन भारत'),
                    $this->topic('modern-india', 'Modern India', 'आधुनिक भारत'),
                    $this->topic('national-movement', 'National Movement', 'राष्ट्रीय आंदोलन'),
                ]),
                $this->master('india-geography', 'Indian Geography', 'भारतीय भूगोल', [
                    $this->topic('physical-geography', 'Physical Geography', 'भौतिक भूगोल'),
                    $this->topic('resources-agriculture', 'Resources and Agriculture', 'संसाधन और कृषि'),
                    $this->topic('population-transport', 'Population and Transport', 'जनसंख्या और परिवहन'),
                    $this->topic('environment-ecology', 'Environment and Ecology', 'पर्यावरण और पारिस्थितिकी'),
                ]),
                $this->master('polity-economy', 'Indian Polity and Economy', 'भारतीय राजनीति और अर्थव्यवस्था', [
                    $this->topic('constitution', 'Constitution and Fundamental Rights', 'संविधान और मौलिक अधिकार'),
                    $this->topic('parliament-judiciary', 'Parliament, Executive and Judiciary', 'संसद, कार्यपालिका और न्यायपालिका'),
                    $this->topic('basic-economics', 'Basic Economics and Banking', 'मूल अर्थशास्त्र और बैंकिंग'),
                    $this->topic('government-programmes', 'Government Programmes', 'सरकारी कार्यक्रम'),
                ]),
                $this->master('national-current', 'National and International Awareness', 'राष्ट्रीय और अंतरराष्ट्रीय जागरूकता', [
                    $this->topic('current-events', 'Current Events', 'समसामयिक घटनाएँ'),
                    $this->topic('awards-books', 'Awards, Books and Authors', 'पुरस्कार, पुस्तकें और लेखक'),
                    $this->topic('organizations-days', 'Organizations and Important Days', 'संगठन और महत्वपूर्ण दिवस'),
                    $this->topic('sports-world', 'National and International Sports', 'राष्ट्रीय और अंतरराष्ट्रीय खेल'),
                ]),
            ]),
            $this->subject('reasoning', 'General Intelligence and Reasoning', 'सामान्य बुद्धिमत्ता और तर्कशक्ति', 1000, 40, 45, 15, [
                $this->master('verbal-reasoning', 'Verbal Reasoning', 'शाब्दिक तर्क', [
                    $this->topic('analogy-classification', 'Analogy and Classification', 'समानता और वर्गीकरण'),
                    $this->topic('series', 'Number and Alphabet Series', 'संख्या और वर्णमाला श्रृंखला'),
                    $this->topic('coding-decoding', 'Coding-Decoding', 'कूटलेखन-कूटवाचन'),
                    $this->topic('word-formation', 'Word Formation and Logical Order', 'शब्द निर्माण और तार्किक क्रम'),
                ]),
                $this->master('analytical-reasoning', 'Analytical Reasoning', 'विश्लेषणात्मक तर्क', [
                    $this->topic('blood-relations', 'Blood Relations', 'रक्त संबंध'),
                    $this->topic('direction-distance', 'Direction and Distance', 'दिशा और दूरी'),
                    $this->topic('ranking-order', 'Ranking and Order', 'क्रम और रैंकिंग'),
                    $this->topic('syllogism-statements', 'Syllogism and Statements', 'न्यायवाक्य और कथन'),
                ]),
                $this->master('arrangement', 'Arrangement and Decision Making', 'व्यवस्था और निर्णय क्षमता', [
                    $this->topic('seating-arrangement', 'Seating Arrangement', 'बैठक व्यवस्था'),
                    $this->topic('puzzles', 'Logical Puzzles', 'तार्किक पहेलियाँ'),
                    $this->topic('calendar-clock', 'Calendar and Clock', 'कैलेंडर और घड़ी'),
                    $this->topic('data-sufficiency', 'Data Sufficiency', 'डेटा पर्याप्तता'),
                ]),
                $this->master('non-verbal', 'Non-Verbal Reasoning', 'अशाब्दिक तर्क', [
                    $this->topic('figure-series', 'Figure Series and Analogy', 'आकृति श्रृंखला और समानता'),
                    $this->topic('mirror-water', 'Mirror and Water Images', 'दर्पण और जल प्रतिबिंब'),
                    $this->topic('paper-folding', 'Paper Folding and Cutting', 'कागज मोड़ना और काटना'),
                    $this->topic('embedded-figures', 'Embedded and Missing Figures', 'अंतर्निहित और लुप्त आकृतियाँ'),
                ]),
            ]),
            $this->subject('quantitative-aptitude', 'Quantitative Aptitude', 'मात्रात्मक योग्यता', 1500, 40, 45, 15, [
                $this->master('number-arithmetic', 'Numbers and Arithmetic', 'संख्या और अंकगणित', [
                    $this->topic('number-system', 'Number System and Simplification', 'संख्या पद्धति और सरलीकरण'),
                    $this->topic('hcf-lcm', 'HCF and LCM', 'महत्तम समापवर्तक और लघुत्तम समापवर्त्य'),
                    $this->topic('fractions-decimals', 'Fractions and Decimals', 'भिन्न और दशमलव'),
                    $this->topic('ratio-proportion', 'Ratio and Proportion', 'अनुपात और समानुपात'),
                ]),
                $this->master('commercial-maths', 'Commercial Mathematics', 'व्यावसायिक गणित', [
                    $this->topic('percentage', 'Percentage', 'प्रतिशत'),
                    $this->topic('profit-loss', 'Profit, Loss and Discount', 'लाभ, हानि और छूट'),
                    $this->topic('simple-compound-interest', 'Simple and Compound Interest', 'साधारण और चक्रवृद्धि ब्याज'),
                    $this->topic('partnership-average', 'Partnership and Average', 'साझेदारी और औसत'),
                ]),
                $this->master('time-work-motion', 'Time, Work and Motion', 'समय, कार्य और गति', [
                    $this->topic('time-work', 'Time and Work', 'समय और कार्य'),
                    $this->topic('pipes-cisterns', 'Pipes and Cisterns', 'पाइप और टंकी'),
                    $this->topic('speed-distance', 'Speed, Time and Distance', 'चाल, समय और दूरी'),
                    $this->topic('trains-boats', 'Trains, Boats and Streams', 'रेलगाड़ी, नाव और धारा'),
                ]),
                $this->master('algebra-geometry-data', 'Algebra, Geometry and Data', 'बीजगणित, ज्यामिति और डेटा', [
                    $this->topic('basic-algebra', 'Basic Algebra', 'मूल बीजगणित'),
                    $this->topic('geometry', 'Geometry', 'ज्यामिति'),
                    $this->topic('mensuration', 'Mensuration', 'क्षेत्रमिति'),
                    $this->topic('data-interpretation', 'Data Interpretation', 'डेटा व्याख्या'),
                ]),
            ]),
            $this->subject('english', 'English', 'अंग्रेजी', 1000, 45, 40, 15, [
                $this->master('english-grammar', 'Grammar', 'व्याकरण', [
                    $this->topic('parts-of-speech', 'Parts of Speech', 'शब्द-भेद'),
                    $this->topic('tenses', 'Tenses', 'काल'),
                    $this->topic('subject-verb-agreement', 'Subject-Verb Agreement', 'कर्ता-क्रिया सामंजस्य'),
                    $this->topic('articles-prepositions', 'Articles and Prepositions', 'आर्टिकल और प्रीपोजिशन'),
                ]),
                $this->master('english-vocabulary', 'Vocabulary', 'शब्दावली', [
                    $this->topic('synonyms-antonyms', 'Synonyms and Antonyms', 'पर्याय और विलोम'),
                    $this->topic('one-word-substitution', 'One-Word Substitution', 'एक शब्द प्रतिस्थापन'),
                    $this->topic('idioms-phrases', 'Idioms and Phrases', 'मुहावरे और वाक्यांश'),
                    $this->topic('spelling', 'Spelling and Usage', 'वर्तनी और प्रयोग'),
                ]),
                $this->master('english-comprehension', 'Comprehension', 'बोध', [
                    $this->topic('reading-comprehension', 'Reading Comprehension', 'पठन बोध'),
                    $this->topic('cloze-test', 'Cloze Test', 'क्लोज टेस्ट'),
                    $this->topic('sentence-sequencing', 'Sentence Sequencing', 'वाक्य क्रम'),
                    $this->topic('summary-inference', 'Summary and Inference', 'सारांश और निष्कर्ष'),
                ]),
                $this->master('english-correction', 'Language Usage', 'भाषा प्रयोग', [
                    $this->topic('error-spotting', 'Error Spotting', 'त्रुटि पहचान'),
                    $this->topic('sentence-improvement', 'Sentence Improvement', 'वाक्य सुधार'),
                    $this->topic('active-passive', 'Active and Passive Voice', 'कर्तृवाच्य और कर्मवाच्य'),
                    $this->topic('direct-indirect', 'Direct and Indirect Speech', 'प्रत्यक्ष और अप्रत्यक्ष कथन'),
                ]),
            ]),
            $this->subject('hindi', 'Hindi', 'हिंदी', 1000, 45, 40, 15, [
                $this->master('hindi-grammar', 'Hindi Grammar', 'हिंदी व्याकरण', [
                    $this->topic('sandhi-samas', 'Sandhi and Samas', 'संधि और समास'),
                    $this->topic('upsarg-pratyay', 'Prefixes and Suffixes', 'उपसर्ग और प्रत्यय'),
                    $this->topic('ling-vachan-karak', 'Gender, Number and Case', 'लिंग, वचन और कारक'),
                    $this->topic('kaal-vachya', 'Tense and Voice', 'काल और वाच्य'),
                ]),
                $this->master('hindi-vocabulary', 'Hindi Vocabulary', 'हिंदी शब्दावली', [
                    $this->topic('paryayvachi-vilom', 'Synonyms and Antonyms', 'पर्यायवाची और विलोम'),
                    $this->topic('anekarthi-shabd', 'Multiple-Meaning Words', 'अनेकार्थी शब्द'),
                    $this->topic('tatsam-tadbhav', 'Tatsam and Tadbhav', 'तत्सम और तद्भव'),
                    $this->topic('vakyaansh-ek-shabd', 'One Word for a Phrase', 'वाक्यांश के लिए एक शब्द'),
                ]),
                $this->master('hindi-usage', 'Hindi Usage', 'हिंदी प्रयोग', [
                    $this->topic('muhavare-lokokti', 'Idioms and Proverbs', 'मुहावरे और लोकोक्तियाँ'),
                    $this->topic('shuddh-vartani', 'Correct Spelling', 'शुद्ध वर्तनी'),
                    $this->topic('vakya-shuddhi', 'Sentence Correction', 'वाक्य शुद्धि'),
                    $this->topic('viram-chinh', 'Punctuation', 'विराम चिह्न'),
                ]),
                $this->master('hindi-comprehension', 'Hindi Comprehension', 'हिंदी बोध', [
                    $this->topic('gadyansh', 'Unseen Prose Passage', 'अपठित गद्यांश'),
                    $this->topic('kavyansh', 'Poetry Passage', 'काव्यांश'),
                    $this->topic('bhavarth', 'Meaning and Interpretation', 'भावार्थ'),
                    $this->topic('kendriya-vichar', 'Central Idea', 'केंद्रीय विचार'),
                ]),
            ]),
            $this->subject('general-science', 'General Science', 'सामान्य विज्ञान', 1000, 50, 40, 10, [
                $this->master('physics', 'Physics', 'भौतिक विज्ञान', [
                    $this->topic('units-motion', 'Units, Measurement and Motion', 'इकाइयाँ, मापन और गति'),
                    $this->topic('work-energy', 'Work, Energy and Power', 'कार्य, ऊर्जा और शक्ति'),
                    $this->topic('heat-light-sound', 'Heat, Light and Sound', 'ऊष्मा, प्रकाश और ध्वनि'),
                    $this->topic('electricity-magnetism', 'Electricity and Magnetism', 'विद्युत और चुंबकत्व'),
                ]),
                $this->master('chemistry', 'Chemistry', 'रसायन विज्ञान', [
                    $this->topic('matter-atom', 'Matter, Atom and Molecule', 'पदार्थ, परमाणु और अणु'),
                    $this->topic('elements-compounds', 'Elements, Compounds and Mixtures', 'तत्व, यौगिक और मिश्रण'),
                    $this->topic('acids-bases-salts', 'Acids, Bases and Salts', 'अम्ल, क्षार और लवण'),
                    $this->topic('daily-life-chemistry', 'Chemistry in Daily Life', 'दैनिक जीवन में रसायन'),
                ]),
                $this->master('biology', 'Biology', 'जीव विज्ञान', [
                    $this->topic('cell-tissues', 'Cell and Tissues', 'कोशिका और ऊतक'),
                    $this->topic('human-body', 'Human Body Systems', 'मानव शरीर तंत्र'),
                    $this->topic('nutrition-disease', 'Nutrition and Diseases', 'पोषण और रोग'),
                    $this->topic('plants-animals', 'Plants and Animals', 'पादप और जंतु'),
                ]),
                $this->master('environment-health', 'Environment and Health', 'पर्यावरण और स्वास्थ्य', [
                    $this->topic('ecosystem', 'Ecosystem and Food Chain', 'पारिस्थितिकी तंत्र और खाद्य श्रृंखला'),
                    $this->topic('pollution', 'Pollution and Conservation', 'प्रदूषण और संरक्षण'),
                    $this->topic('public-health', 'Public Health and Hygiene', 'जनस्वास्थ्य और स्वच्छता'),
                    $this->topic('scientific-developments', 'Everyday Scientific Developments', 'दैनिक वैज्ञानिक विकास'),
                ]),
            ]),
            $this->subject('computer', 'Computer Knowledge', 'कंप्यूटर ज्ञान', 500, 55, 35, 10, [
                $this->master('computer-fundamentals', 'Computer Fundamentals', 'कंप्यूटर मूलभूत ज्ञान', [
                    $this->topic('hardware-software', 'Hardware and Software', 'हार्डवेयर और सॉफ्टवेयर'),
                    $this->topic('input-output', 'Input, Output and Storage Devices', 'इनपुट, आउटपुट और स्टोरेज उपकरण'),
                    $this->topic('number-system-computer', 'Computer Number Systems', 'कंप्यूटर संख्या पद्धति'),
                    $this->topic('operating-system', 'Operating Systems', 'ऑपरेटिंग सिस्टम'),
                ]),
                $this->master('office-tools', 'Office Productivity Tools', 'ऑफिस उत्पादकता उपकरण', [
                    $this->topic('word-processing', 'Word Processing', 'वर्ड प्रोसेसिंग'),
                    $this->topic('spreadsheets', 'Spreadsheets', 'स्प्रेडशीट'),
                    $this->topic('presentations', 'Presentations', 'प्रेजेंटेशन'),
                    $this->topic('files-folders', 'Files and Folders', 'फाइल और फोल्डर'),
                ]),
                $this->master('internet-networking', 'Internet and Networking', 'इंटरनेट और नेटवर्किंग', [
                    $this->topic('internet-web', 'Internet and World Wide Web', 'इंटरनेट और वर्ल्ड वाइड वेब'),
                    $this->topic('email-communication', 'Email and Digital Communication', 'ईमेल और डिजिटल संचार'),
                    $this->topic('network-basics', 'Networking Basics', 'नेटवर्किंग की मूल बातें'),
                    $this->topic('cloud-services', 'Cloud and Online Services', 'क्लाउड और ऑनलाइन सेवाएँ'),
                ]),
                $this->master('digital-awareness', 'Digital Awareness and Security', 'डिजिटल जागरूकता और सुरक्षा', [
                    $this->topic('cyber-security', 'Cyber Security and Malware', 'साइबर सुरक्षा और मैलवेयर'),
                    $this->topic('digital-payments', 'Digital Payments', 'डिजिटल भुगतान'),
                    $this->topic('e-governance', 'E-Governance Services', 'ई-गवर्नेंस सेवाएँ'),
                    $this->topic('computer-abbreviations', 'Common Computer Abbreviations', 'सामान्य कंप्यूटर संक्षिप्ताक्षर'),
                ]),
            ]),
        ];
    }

    /** @param array<int,array<string,mixed>> $masters */
    private function subject(string $code, string $en, string $hi, int $weight, int $easy, int $medium, int $hard, array $masters): array
    {
        // The active syllabus contract uses one fixed, published difficulty preset.
        // Keep the legacy arguments so old fixture declarations remain readable.
        return ['code' => $code, 'name_en' => $en, 'name_hi' => $hi, 'weight_bps' => $weight,
            'easy_pct' => 20, 'medium_pct' => 50, 'hard_pct' => 30,
            'expected_time_seconds' => 55, 'masters' => $masters];
    }

    /** @param array<int,array<string,string>> $categories */
    private function master(string $code, string $en, string $hi, array $categories): array
    {
        return ['code' => $code, 'name_en' => $en, 'name_hi' => $hi, 'categories' => $categories];
    }

    private function topic(string $code, string $en, string $hi): array
    {
        return ['code' => $code, 'name_en' => $en, 'name_hi' => $hi];
    }
}
