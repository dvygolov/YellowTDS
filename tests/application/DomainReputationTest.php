<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../code/admin/domainreputationlib.php';

class DomainReputationTest extends TestCase
{
    public function testHostIsNormalizedForReputationApis(): void
    {
        $this->assertSame('example.com', reputation_host('https://*.Example.com:8443/path?x=1'));
        $this->assertSame('shop.example.com', reputation_host('*.shop.example.com'));
        $this->assertSame('example.com', reputation_host('example.com:8080'));
        $this->assertSame('2001:db8::1', reputation_host('[2001:db8::1]:443'));
        $this->assertSame('2001:db8::1', reputation_host('2001:db8::1'));
        $this->assertSame('localhost', reputation_host('  localhost.  '));
    }

    public function testVirusTotalReportIsMapped(): void
    {
        $result = reputation_virustotal([
            'attributes' => [
                'last_analysis_stats' => [
                    'harmless' => 60,
                    'malicious' => 2,
                    'suspicious' => 1,
                    'undetected' => 7,
                    'timeout' => 0,
                ],
                'reputation' => -12,
                'categories' => [
                    'Criminal IP' => 'phishing',
                    'AlphaSOC' => 'Phishing',
                    'ZeroCERT' => '',
                ],
            ],
        ]);

        $this->assertSame('ok', $result['status']);
        $this->assertSame(2, $result['malicious']);
        $this->assertSame(1, $result['suspicious']);
        $this->assertSame(70, $result['engines']);
        $this->assertSame(-12, $result['reputation']);
        $this->assertSame(['phishing'], $result['categories']);
    }

    public function testEmptyVirusTotalReportIsUnflagged(): void
    {
        $result = reputation_virustotal([]);

        $this->assertSame(0, $result['malicious']);
        $this->assertSame(0, $result['engines']);
        $this->assertSame([], $result['categories']);
    }

    public function testSafeBrowsingMatchesBecomeThreats(): void
    {
        $clean = reputation_safebrowsing([]);
        $this->assertSame('clean', $clean['status']);
        $this->assertSame([], $clean['threats']);

        $threat = reputation_safebrowsing([
            ['threatType' => 'MALWARE', 'platformType' => 'ANY_PLATFORM'],
            ['threatType' => 'MALWARE', 'platformType' => 'ANY_PLATFORM'],
            ['threatType' => 'SOCIAL_ENGINEERING', 'platformType' => 'ANY_PLATFORM'],
        ]);
        $this->assertSame('threat', $threat['status']);
        $this->assertSame(['MALWARE', 'SOCIAL_ENGINEERING'], $threat['threats']);
    }
}
