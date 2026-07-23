<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if ($source === false) {
    throw new RuntimeException('public/index.php missing');
}

$start = strpos($source, 'function wenzel_lead_pdf_binary');
$end = strpos($source, 'function wenzel_lead_pdf_with_documents_binary', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Lead PDF function not found');
}
$leadPdf = substr($source, $start, $end - $start);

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
