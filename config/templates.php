<?php

/*
 * Built-in project templates, offered to every organization when it creates
 * a project. Texts are given per language. Dates ("start", "due") are days
 * from the project's start. Budget shares are hundredths of a percent of the
 * project's total, by budget category name (see BudgetCategory::DEFAULTS).
 * The format is the one App\Support\Projects\Templates::capture() writes.
 */

$t = fn (string $en, string $am, string $om) => ['en' => $en, 'am' => $am, 'om' => $om];

return [

    'building' => [
        'name' => $t('Building construction', 'የሕንፃ ግንባታ', 'Ijaarsa gamoo'),
        'description' => $t('Design and permits through to handover, in seven stages, with inspection fields.', 'ከዲዛይንና ፈቃድ እስከ ርክክብ፣ በሰባት ደረጃዎች፣ ከምርመራ መስኮች ጋር።', 'Dizaayinii fi hayyama irraa hanga harka kennaatti, sadarkaa torbaan, dirreewwan sakatta\'iinsaa wajjin.'),
        'payload' => [
            'version' => 1,
            'milestones' => [
                ['key' => 'permits', 'name' => $t('Design and permits approved', 'ዲዛይንና ፈቃድ ጸድቋል', 'Dizaayinii fi hayyamni raggaasifame'), 'due' => 30],
                ['key' => 'foundation', 'name' => $t('Foundation complete', 'መሠረት ተጠናቋል', 'Hundeen xumurame'), 'due' => 75],
                ['key' => 'structure', 'name' => $t('Structure complete', 'መዋቅር ተጠናቋል', 'Caasaan xumurame'), 'due' => 165],
                ['key' => 'handover', 'name' => $t('Handover', 'ርክክብ', 'Harka kennaa'), 'due' => 270],
            ],
            'labels' => [
                ['name' => $t('Safety', 'ደህንነት', 'Nageenya'), 'color' => '#dc2626'],
                ['name' => $t('Inspection', 'ምርመራ', 'Sakatta\'iinsa'), 'color' => '#2563eb'],
            ],
            'fields' => [
                ['name' => $t('Contractor', 'ተቋራጭ', 'Kontiraaktara'), 'type' => 'text', 'show_in_list' => true],
                ['name' => $t('Floor', 'ፎቅ', 'Darbii'), 'type' => 'select', 'options' => ['G', 'G+1', 'G+2', 'G+3', 'Roof'], 'show_in_list' => true],
                ['name' => $t('Inspection passed', 'ምርመራ አልፏል', 'Sakatta\'iinsa darbe'), 'type' => 'checkbox'],
            ],
            'tasks' => [
                ['key' => 'design', 'title' => $t('Architectural and structural design', 'የሥነ ሕንፃና የመዋቅር ዲዛይን', 'Dizaayinii arkitektaraa fi caasaa'), 'priority' => 'high', 'start' => 0, 'due' => 20, 'milestone' => 'permits'],
                ['key' => 'permit', 'title' => $t('Building permit from the city', 'ከከተማው የግንባታ ፈቃድ', 'Hayyama ijaarsaa magaalaa irraa'), 'priority' => 'high', 'start' => 15, 'due' => 30, 'milestone' => 'permits'],
                ['key' => 'site', 'title' => $t('Site clearing and setting out', 'የቦታ ጽዳትና ልኬት', 'Iddoo qulqulleessuu fi safaruu'), 'start' => 31, 'due' => 40, 'labels' => [$t('Safety', 'ደህንነት', 'Nageenya')]],
                ['key' => 'excavation', 'title' => $t('Excavation', 'ቁፋሮ', 'Qotiinsa lafaa'), 'start' => 41, 'due' => 55, 'milestone' => 'foundation', 'labels' => [$t('Safety', 'ደህንነት', 'Nageenya')]],
                ['key' => 'footing', 'title' => $t('Footings and foundation', 'ፉቲንግና መሠረት', 'Miilla fi hundee'), 'priority' => 'high', 'start' => 56, 'due' => 75, 'milestone' => 'foundation'],
                ['key' => 'footing-inspection', 'parent' => 'footing', 'title' => $t('Foundation inspection', 'የመሠረት ምርመራ', 'Sakatta\'iinsa hundee'), 'due' => 75, 'labels' => [$t('Inspection', 'ምርመራ', 'Sakatta\'iinsa')]],
                ['key' => 'frame', 'title' => $t('Columns, beams and slabs', 'ኮለን፣ ቢምና ስላብ', 'Utubaa, jirma fi saphaphuu'), 'priority' => 'high', 'start' => 76, 'due' => 150, 'milestone' => 'structure'],
                ['key' => 'masonry', 'title' => $t('Masonry walls', 'የግንብ ሥራ', 'Dallaa dhagaa'), 'start' => 120, 'due' => 165, 'milestone' => 'structure'],
                ['key' => 'roof', 'title' => $t('Roofing', 'የጣሪያ ሥራ', 'Hojii baaxii'), 'start' => 151, 'due' => 180],
                ['key' => 'services', 'title' => $t('Electrical and plumbing', 'ኤሌክትሪክና የቧንቧ ሥራ', 'Elektirikii fi ujummoo bishaanii'), 'start' => 166, 'due' => 215],
                ['key' => 'finishing', 'title' => $t('Plastering, painting and finishing', 'ልስን፣ ቀለምና ማጠናቀቂያ', 'Shaaruu, halluu dibuu fi xumura'), 'start' => 200, 'due' => 255],
                ['key' => 'final-inspection', 'title' => $t('Final inspection and snag list', 'የመጨረሻ ምርመራና የጉድለት ዝርዝር', 'Sakatta\'iinsa xumuraa fi tarree hanqinaalee'), 'priority' => 'high', 'start' => 256, 'due' => 265, 'milestone' => 'handover', 'labels' => [$t('Inspection', 'ምርመራ', 'Sakatta\'iinsa')]],
                ['key' => 'handover', 'title' => $t('Handover to the client', 'ለደንበኛው ርክክብ', 'Maamilaaf harka kennuu'), 'priority' => 'high', 'due' => 270, 'milestone' => 'handover'],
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
                ['trigger' => 'priority_high', 'action' => 'label', 'value' => $t('Safety', 'ደህንነት', 'Nageenya')],
            ],
        ],
    ],

    'ngo' => [
        'name' => $t('NGO programme', 'የበጎ አድራጎት ፕሮግራም', 'Sagantaa dhaabbata miti-mootummaa'),
        'description' => $t('From inception to final evaluation, with quarterly donor reports.', 'ከጅማሮ እስከ የመጨረሻ ግምገማ፣ በየሩብ ዓመቱ ለለጋሽ ሪፖርት።', 'Jalqabaa hanga madaallii xumuraatti, gabaasa deeggartootaa kurmaana kurmaanaan wajjin.'),
        'payload' => [
            'version' => 1,
            'milestones' => [
                ['key' => 'inception', 'name' => $t('Inception report submitted', 'የጅማሮ ሪፖርት ገብቷል', 'Gabaasni jalqabaa dhiyaate'), 'due' => 30],
                ['key' => 'midterm', 'name' => $t('Mid-term review', 'የአጋማሽ ግምገማ', 'Gamaaggama walakkaa'), 'due' => 180],
                ['key' => 'close', 'name' => $t('Programme close', 'የፕሮግራም መዝጊያ', 'Cufiinsa sagantaa'), 'due' => 365],
            ],
            'labels' => [
                ['name' => $t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa'), 'color' => '#7c3aed'],
            ],
            'fields' => [
                ['name' => $t('Woreda', 'ወረዳ', 'Aanaa'), 'type' => 'text', 'show_in_list' => true],
                ['name' => $t('Beneficiaries', 'ተጠቃሚዎች', 'Fayyadamtoota'), 'type' => 'number'],
            ],
            'tasks' => [
                ['key' => 'kickoff', 'title' => $t('Kick-off with partners and local government', 'ከአጋሮችና ከአካባቢ መንግሥት ጋር ማስጀመሪያ', 'Jalqabsiisa hirmaattota fi bulchiinsa naannoo wajjin'), 'priority' => 'high', 'start' => 0, 'due' => 10, 'milestone' => 'inception'],
                ['key' => 'baseline', 'title' => $t('Baseline survey', 'የመነሻ ጥናት', 'Qorannoo bu\'uuraa'), 'priority' => 'high', 'start' => 10, 'due' => 30, 'milestone' => 'inception'],
                ['key' => 'inception-report', 'title' => $t('Inception report', 'የጅማሮ ሪፖርት', 'Gabaasa jalqabaa'), 'start' => 25, 'due' => 30, 'milestone' => 'inception', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa')]],
                ['key' => 'procure', 'title' => $t('Procurement of supplies', 'የአቅርቦት ግዥ', 'Bittaa meeshaalee'), 'start' => 31, 'due' => 60],
                ['key' => 'training', 'title' => $t('Training of community facilitators', 'የማኅበረሰብ አመቻቾች ሥልጠና', 'Leenjii mijeessitoota hawaasaa'), 'start' => 45, 'due' => 75],
                ['key' => 'activities', 'title' => $t('Field activities', 'የመስክ ሥራዎች', 'Hojiiwwan dirree'), 'start' => 76, 'due' => 330],
                ['key' => 'q1', 'title' => $t('Quarter 1 report to donor', 'የ1ኛ ሩብ ዓመት ሪፖርት ለለጋሽ', 'Gabaasa kurmaana 1ffaa deeggartootaaf'), 'due' => 90, 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa')]],
                ['key' => 'q2', 'title' => $t('Quarter 2 report to donor', 'የ2ኛ ሩብ ዓመት ሪፖርት ለለጋሽ', 'Gabaasa kurmaana 2ffaa deeggartootaaf'), 'due' => 180, 'milestone' => 'midterm', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa')]],
                ['key' => 'q3', 'title' => $t('Quarter 3 report to donor', 'የ3ኛ ሩብ ዓመት ሪፖርት ለለጋሽ', 'Gabaasa kurmaana 3ffaa deeggartootaaf'), 'due' => 270, 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa')]],
                ['key' => 'evaluation', 'title' => $t('Final evaluation', 'የመጨረሻ ግምገማ', 'Madaallii xumuraa'), 'priority' => 'high', 'start' => 330, 'due' => 355, 'milestone' => 'close'],
                ['key' => 'final-report', 'title' => $t('Final report to donor', 'የመጨረሻ ሪፖርት ለለጋሽ', 'Gabaasa xumuraa deeggartootaaf'), 'priority' => 'high', 'start' => 350, 'due' => 365, 'milestone' => 'close', 'labels' => [$t('Donor report', 'የለጋሽ ሪፖርት', 'Gabaasa deeggartootaa')]],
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
