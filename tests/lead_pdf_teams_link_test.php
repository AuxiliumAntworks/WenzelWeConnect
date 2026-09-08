<?php
declare(strict_types=1);

$leadPdf = (string)file_get_contents(dirname(__DIR__).'/app/Views/LeadPdfRenderer.php');

foreach ([
    "\$teamsJoinUrl=trim((string)(\$lead['teams_join_url']??''));",
    '<a class="teams-meeting-link" href="',
    '>Teams Besprechung</a>',
    '.teams-meeting-link{color:#365314;text-decoration:underline}',
] as $needle) {
    if (!str_contains($leadPdf, $needle)) {
        throw new RuntimeException('Lead PDF Teams link rule missing: '.$needle);
    }
}

if (str_contains($leadPdf, "['Teams',(!empty(\$lead['teams_join_url']) ? (string)\$lead['teams_join_url']")) {
    throw new RuntimeException('Raw Teams URL is still rendered as visible PDF text');
}
if (preg_match('/teams-meeting-link[^}]*font-size/i', $leadPdf)) {
    throw new RuntimeException('Teams link must inherit the existing PDF font size');
}

echo "lead PDF Teams link test passed\n";
