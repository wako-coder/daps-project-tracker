<?php

/*
 * Built-in project templates, offered to every organization when it creates
 * a project. Texts are given per language. Dates ("start", "due") are days
 * from the project's start. Budget shares are hundredths of a percent of the
 * project's total, by budget category name (see BudgetCategory::DEFAULTS).
 * The format is the one App\Support\Projects\Templates::capture() writes.
 */

$t = fn (string $en, string $am) => ['en' => $en, 'am' => $am];

return [

    'building' => [
        'name' => $t('Building construction', 'የሕንፃ ግንባታ'),
        'description' => $t('Design and permits through to handover, in seven stages, with inspection fields.', 'ከዲዛይንና ፈቃድ እስከ ርክክብ፣ በሰባት ደረጃዎች፣ ከምርመራ መስኮች ጋር።'),
        'payload' => [
            'version' => 1,
            'milestones' => [
                ['key' => 'permits', 'name' => $t('Design and permits approved', 'ዲዛይንና ፈቃድ ጸድቋል'), 'due' => 30],
                ['key' => 'foundation', 'name' => $t('Foundation complete', 'መሠረት ተጠናቋል'), 'due' => 75],
                ['key' => 'structure', 'name' => $t('Structure complete', 'መዋቅር ተጠናቋል'), 'due' => 165],
                ['key' => 'handover', 'name' => $t('Handover', 'ርክክብ'), 'due' => 270],
            ],
            'labels' => [
                ['name' => $t('Safety', 'ደህንነት'), 'color' => '#dc2626'],
                ['name' => $t('Inspection', 'ምርመራ'), 'color' => '#2563eb'],
            ],
            'fields' => [
                ['name' => $t('Contractor', 'ተቋራጭ'), 'type' => 'text', 'show_in_list' => true],
                ['name' => $t('Floor', 'ፎቅ'), 'type' => 'select', 'options' => ['G', 'G+1', 'G+2', 'G+3', 'Roof'], 'show_in_list' => true],
                ['name' => $t('Inspection passed', 'ምርመራ አልፏል'), 'type' => 'checkbox'],
            ],
            'tasks' => [
                ['key' => 'design', 'title' => $t('Architectural and structural design', 'የሥነ ሕንፃና የመዋቅር ዲዛይን'), 'priority' => 'high', 'start' => 0, 'due' => 20, 'milestone' => 'permits'],
                ['key' => 'permit', 'title' => $t('Building permit from the city', 'ከከተማው የግንባታ ፈቃድ'), 'priority' => 'high', 'start' => 15, 'due' => 30, 'milestone' => 'permits'],
                ['key' => 'site', 'title' => $t('Site clearing and setting out', 'የቦታ ጽዳትና ልኬት'), 'start' => 31, 'due' => 40, 'labels' => [$t('Safety', 'ደህንነት')]],
                ['key' => 'excavation', 'title' => $t('Excavation', 'ቁፋሮ'), 'start' => 41, 'due' => 55, 'milestone' => 'foundation', 'labels' => [$t('Safety', 'ደህንነት')]],
                ['key' => 'footing', 'title' => $t('Footings and foundation', 'ፉቲንግና መሠረት'), 'priority' => 'high', 'start' => 56, 'due' => 75, 'milestone' => 'foundation'],
                ['key' => 'footing-inspection', 'parent' => 'footing', 'title' => $t('Foundation inspection', 'የመሠረት ምርመራ'), 'due' => 75, 'labels' => [$t('Inspection', 'ምርመራ')]],
                ['key' => 'frame', 'title' => $t('Columns, beams and slabs', 'ኮለን፣ ቢምና ስላብ'), 'priority' => 'high', 'start' => 76, 'due' => 150, 'milestone' => 'structure'],
                ['key' => 'masonry', 'title' => $t('Masonry walls', 'የግንብ ሥራ'), 'start' => 120, 'due' => 165, 'milestone' => 'structure'],
                ['key' => 'roof', 'title' => $t('Roofing', 'የጣሪያ ሥራ'), 'start' => 151, 'due' => 180],
                ['key' => 'services', 'title' => $t('Electrical and plumbing', 'ኤሌክትሪክና የቧንቧ ሥራ'), 'start' => 166, 'due' => 215],
                ['key' => 'finishing', 'title' => $t('Plastering, painting and finishing', 'ልስን፣ ቀለምና ማጠናቀቂያ'), 'start' => 200, 'due' => 255],
                ['key' => 'final-inspection', 'title' => $t('Final inspection and snag list', 'የመጨረሻ ምርመራና የጉድለት ዝርዝር'), 'priority' => 'high', 'start' => 256, 'due' => 265, 'milestone' => 'handover', 'labels' => [$t('Inspection', 'ምርመራ')]],
                ['key' => 'handover', 'title' => $t('Handover to the client', 'ለደንበኛው ርክክብ'), 'priority' => 'high', 'due' => 270, 'milestone' => 'handover'],
            ],
            'dependencies' => [
                ['permit', 'design'], ['site', 'permit'], ['excavation', 'site'], ['footing', 'excavation'],
                ['frame', 'footing'], ['masonry', 'frame'], ['roof', 'frame'], ['services', 'masonry'],
                ['finishing', 'services'], ['final-inspection', 'finishing'], ['handover', 'final-inspection'],
            ],
            'budget' => [
                ['category' => 'Materials', 'share' => 4500],
                ['category' => 'Labour', 'share' => 2500],
                ['category' => 'Equipment', 'share' => 1000],
                ['category' => 'Subcontractors', 'share' => 1000],
                ['category' => 'Permits and fees', 'share' => 300],
                ['category' => 'Transport', 'share' => 300],
                ['category' => 'Other', 'share' => 400],
            ],
            'automations' => [
                ['trigger' => 'priority_high', 'action' => 'label', 'value' => $t('Safety', 'ደህንነት')],
            ],
        ],
    ],

    'ngo' => [
        'name' => $t('NGO programme', 'የበጎ አድራጎት ፕሮግራም'),
        'description' => $t('From inception to final evaluation, with quarterly donor reports.', 'ከጅማሮ እስከ የመጨረሻ ግምገማ፣ በየሩብ ዓመቱ ለለጋሽ ሪፖርት።'),
        'payload' => [
            'version' => 1,
            'milestones' => [
                ['key' => 'inception', 'name' => $t('Inception report submitted', 'የጅማሮ ሪፖርት ገብቷል'), 'due' => 30],
                ['key' => 'midterm', 'name' => $t('Mid-term review', 'የአጋማሽ ግምገማ'), 'due' => 180],
                ['key' => 'close', 'name' => $t('Programme close', 'የፕሮግራም መዝጊያ'), 'due' => 365],
            ],
            'labels' => [
                ['name' => $t('Donor report', 'የለጋሽ ሪፖርት'), 'color' => '#7c3aed'],
            ],
            'fields' => [
                ['name' => $t('Woreda', 'ወረዳ'), 'type' => 'text', 'show_in_list' => true],
                ['name' => $t('Beneficiaries', 'ተጠቃሚዎች'), 'type' => 'number'],
            ],
            'tasks' => [
                ['key' => 'kickoff', 'title' => $t('Kick-off with partners and local government', 'ከአጋሮችና ከአካባቢ መንግሥት ጋር ማስጀመሪያ'), 'priority' => 'high', 'start' => 0, 'due' => 10, 'milestone' => 'inception'],
                ['key' => 'baseline', 'title' => $t('Baseline survey', 'የመነሻ ጥናት'), 'priority' => 'high', 'start' => 10, 'due' => 30, 'milestone' => 'inception'],
                ['key' => 'inception-report', 'title' => $t('Inception report', 'የጅማሮ ሪፖርት'), 'start' => 25, 'due' => 30, 'milestone' => 'inception', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት')]],
                ['key' => 'procure', 'title' => $t('Procurement of supplies', 'የአቅርቦት ግዥ'), 'start' => 31, 'due' => 60],
                ['key' => 'training', 'title' => $t('Training of community facilitators', 'የማኅበረሰብ አመቻቾች ሥልጠና'), 'start' => 45, 'due' => 75],
                ['key' => 'activities', 'title' => $t('Field activities', 'የመስክ ሥራዎች'), 'start' => 76, 'due' => 330],
                ['key' => 'q1', 'title' => $t('Quarter 1 report to donor', 'የ1ኛ ሩብ ዓመት ሪፖርት ለለጋሽ'), 'due' => 90, 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት')]],
                ['key' => 'q2', 'title' => $t('Quarter 2 report to donor', 'የ2ኛ ሩብ ዓመት ሪፖርት ለለጋሽ'), 'due' => 180, 'milestone' => 'midterm', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት')]],
                ['key' => 'q3', 'title' => $t('Quarter 3 report to donor', 'የ3ኛ ሩብ ዓመት ሪፖርት ለለጋሽ'), 'due' => 270, 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት')]],
                ['key' => 'evaluation', 'title' => $t('Final evaluation', 'የመጨረሻ ግምገማ'), 'priority' => 'high', 'start' => 330, 'due' => 355, 'milestone' => 'close'],
                ['key' => 'final-report', 'title' => $t('Final report to donor', 'የመጨረሻ ሪፖርት ለለጋሽ'), 'priority' => 'high', 'start' => 350, 'due' => 365, 'milestone' => 'close', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት')]],
            ],
            'dependencies' => [
                ['inception-report', 'baseline'], ['activities', 'training'], ['training', 'procure'], ['final-report', 'evaluation'],
            ],
            'budget' => [
                ['category' => 'Labour', 'share' => 4000],
                ['category' => 'Materials', 'share' => 3000],
                ['category' => 'Transport', 'share' => 1500],
                ['category' => 'Other', 'share' => 1500],
            ],
            'automations' => [],
        ],
    ],

];
