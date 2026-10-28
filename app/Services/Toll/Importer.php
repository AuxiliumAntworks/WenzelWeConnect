<?php
declare(strict_types=1);
namespace App\Services\Toll;

use Closure;
use RuntimeException;
use Throwable;

final class Importer
{
    private Closure $fetch;
    private array $documents = [];
    private array $failures = [];
    private int $requestCount = 0;

    public function __construct(?callable $fetch = null, private readonly PdfText $pdf = new PdfText())
    {
        $this->fetch = Closure::fromCallable($fetch ?? [new OfficialSourceClient(), 'fetch']);
    }

    private function document(string $url, array $hosts): array
    {
        OfficialSourceClient::validateUrl($url, $hosts);
        $key = hash('sha256', $url.'|'.implode(',', $hosts));
        if (isset($this->failures[$key])) { throw $this->failures[$key]; }
        if (!isset($this->documents[$key])) {
            $this->requestCount++;
            try { $document = ($this->fetch)($url, $hosts); }
            catch (Throwable $error) { $this->failures[$key] = $error; throw $error; }
            OfficialSourceClient::validateUrl($document['url'], $hosts);
            if (strlen($document['body'])>OfficialSourceClient::MAX_BYTES) { throw new RuntimeException('Quelldatei zu groß.'); }
            $this->documents[$key] = $document;
        }
        return $this->documents[$key];
    }

    public function source(array $source): array
    {
        $evidence = [];
        if (isset($source['index_url'])) {
            $index = $this->document($source['index_url'], $source['allowed_hosts']);
            $doc = new HtmlDocument($index['body']);
            $links = [];
            foreach ($doc->xpath->query('//a[@href]') as $link) {
                $href = $link->getAttribute('href');
                if (!preg_match($source['link_pattern'], $href)) { continue; }
                $url = OfficialSourceClient::resolve($index['url'], $href);
                OfficialSourceClient::validateUrl($url, $source['allowed_hosts']);
                $links[$url] = true;
            }
            if (count($links)!==1) { throw new RuntimeException('Tarifdokument fehlt oder ist mehrdeutig auf der offiziellen Übersichtsseite.'); }
            $url = array_key_first($links);
            $evidence[] = $index;
        } else { $url = $source['url']; }
        $document = $this->document($url, $source['allowed_hosts']);
        $evidence[] = $document;
        $body = $source['format']==='pdf' ? $this->pdf->extract($document['body']) : $document['body'];
        $parsed = (new TariffParser())->parse($source['adapter'], $body);
        return ['schema_version'=>1, 'parser_version'=>TariffParser::VERSION, 'source_id'=>$source['id'],
            'country'=>$source['country'], 'publisher'=>$source['publisher'], 'source_url'=>$document['url'],
            'source_sha256'=>hash('sha256', $document['body']), 'coverage'=>'partial',
            'limitations'=>$source['limits'], 'calculation_ready'=>false] + $parsed + ['evidence'=>$evidence];
    }

    public function run(array $sources, ?SnapshotStore $store = null): array
    {
        $start = hrtime(true);
        $this->documents = [];
        $this->failures = [];
        $this->requestCount = 0;
        $report = ['started_at'=>gmdate('c'), 'mode'=>$store ? 'import' : 'check', 'sources'=>[], 'ok'=>true, 'calculation_ready'=>false];
        foreach ($sources as $id=>$source) {
            try {
                $data = $this->source($source);
                $status = $store ? $store->save($data) : 'checked';
                $report['sources'][$id] = ['status'=>$status, 'rates'=>count($data['rates']), 'valid_from'=>$data['valid_from'],
                    'valid_to'=>$data['valid_to'], 'source_url'=>$data['source_url'], 'sha256'=>$data['source_sha256'],
                    'coverage'=>$data['coverage'], 'limitations'=>$data['limitations']];
            } catch (Throwable $error) {
                $report['ok'] = false;
                $report['sources'][$id] = ['status'=>'error', 'message'=>$error->getMessage(), 'previous_snapshot_preserved'=>true];
            }
        }
        $report['http_requests'] = $this->requestCount;
        $report['duration_ms'] = round((hrtime(true)-$start)/1000000, 1);
        $report['peak_memory_bytes'] = memory_get_peak_usage(true);
        $store?->recordRun($report);
        return $report;
    }
}
