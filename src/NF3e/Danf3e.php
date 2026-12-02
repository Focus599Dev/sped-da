<?php

declare(strict_types=1);

namespace NFePHP\DA\NF3e;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use Exception;
use NFePHP\DA\Legacy\Common;
use NFePHP\DA\Legacy\Pdf;

/**
 * Gerador oficial de DANF3E (Documento Auxiliar da Nota Fiscal de Energia Elétrica Eletrônica - Modelo 66)
 * conforme MOC 1.00a – Anexo II (ENCAT).
 */
class Danf3e extends Common
{
    protected string $xml = '';
    protected string $logo = '';
    protected ?Pdf $pdf = null;
    protected ?DOMDocument $dom = null;
    protected string $fontePadrao = 'Helvetica';

    protected string $orientacao = 'P';
    protected string $papel = 'A4';
    protected float $xMargin = 6.0;
    protected float $wPrint = 198.0;
    protected float $hPrint = 285.0;
    protected int $pageCount = 0;

    // Emitente
    protected string $emitNome = '';
    protected string $emitCnpj = '';
    protected string $emitIe = '';
    protected string $emitEndereco = '';

    // Destinatário & Acessante
    protected string $destNome = '';
    protected string $destCnpj = '';
    protected string $destCpf = '';
    protected string $destIdOutros = '';
    protected string $destIe = '';
    protected string $destEndereco = '';

    protected string $idAcesso = '';
    protected string $idCodCliente = '';
    protected string $xNomeUC = '';
    protected string $tpClasse = '';
    protected string $tpFase = '';

    // Identificação & Protocolo
    protected string $nNF = '';
    protected string $serie = '';
    protected string $dhEmi = '';
    protected string $tpAmb = '1';
    protected string $tpEmis = '1';
    protected string $chave = '';
    protected string $nProt = '';
    protected string $dhRecbto = '';
    protected string $qrCodNF3e = '';
    protected string $urlConsulta = 'https://dfe-portal.svrs.rs.gov.br/nf3e/consulta';

    // Fatura & Pagamento
    protected string $competFat = '';
    protected string $dVencFat = '';
    protected string $dProxLeitura = '';
    protected string $nFat = '';
    protected string $codBarras = '';
    protected string $codDebAuto = '';
    protected string $urlPix = '';

    // Datas de Leitura (primeiro medidor)
    protected string $dMedAnt = '';
    protected string $dMedAtu = '';
    protected ?int $diasFaturados = null;

    // Totais
    protected float $totalVProd = 0.0;
    protected float $totalVBC = 0.0;
    protected float $totalVICMS = 0.0;
    protected float $totalVFCP = 0.0;
    protected float $totalVPIS = 0.0;
    protected float $totalVCOFINS = 0.0;
    protected float $totalVNF = 0.0;
    protected bool $hasIbsCbs = false;
    protected float $totalVBCIBSCBS = 0.0;
    protected float $totalVIBS = 0.0;
    protected float $totalVCBS = 0.0;

    // Complementares & Fisco & RespTec
    protected string $infCpl = '';
    protected string $infAdFisco = '';
    /** @var array<string, string>|null */
    protected ?array $respTec = null;

    /** @var list<array<string, mixed>> */
    protected array $itens = [];
    /** @var list<array<string, string>> */
    protected array $grandezasContratadas = [];
    /** @var list<array<string, string>> */
    protected array $medidores = [];
    /** @var list<array<string, mixed>> */
    protected array $historicoAneel = [];

    protected float $somaBasePis = 0.0;
    protected float $aliquotaPis = 0.0;
    protected float $somaBaseCofins = 0.0;
    protected float $aliquotaCofins = 0.0;

    public function __construct(string $xmlString = '', string $logoPath = '')
    {
        $this->xml = $xmlString;
        $this->logo = $logoPath;

        if ($this->xml !== '') {
            $this->dom = new DOMDocument();
            $prevErrors = libxml_use_internal_errors(true);
            try {
                $loaded = $this->dom->loadXML($this->xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                if (!$loaded) {
                    throw new \InvalidArgumentException('XML NF3e inválido para geração de DANF3E.');
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($prevErrors);
            }
            $this->parseXml();
        }
    }

    public function isGrupoA(): bool
    {
        return count($this->grandezasContratadas) > 0;
    }

    public function isHomologacao(): bool
    {
        return $this->tpAmb === '2';
    }

    public function isContingencia(): bool
    {
        return $this->tpEmis !== '' && $this->tpEmis !== '1';
    }

    public function getPageCount(): int
    {
        return $this->pageCount;
    }

    protected function parseXml(): void
    {
        if ($this->dom === null) {
            return;
        }

        $this->parseEmitente();
        $this->parseDestinatarioEAcessante();
        $this->parseIdentificacaoEProtocolo();
        $this->parseFatura();
        $this->parseGrandezasEMedidores();
        $this->parseItens();
        $this->parseTotais();
        $this->parseHistoricoAneel();
        $this->parseAdicionaisERespTec();
    }

    protected function parseEmitente(): void
    {
        $emitNode = $this->dom?->getElementsByTagName('emit')->item(0);
        if (!$emitNode instanceof DOMElement) {
            return;
        }

        $this->emitNome = $this->pSimpleGetValue($emitNode, 'xNome');
        $this->emitCnpj = $this->pSimpleGetValue($emitNode, 'CNPJ');
        $this->emitIe = $this->pSimpleGetValue($emitNode, 'IE');

        $ender = $emitNode->getElementsByTagName('enderEmit')->item(0);
        if ($ender instanceof DOMElement) {
            $this->emitEndereco = $this->formatAddressWithoutCountry($ender);
        }
    }

    protected function parseDestinatarioEAcessante(): void
    {
        $destNode = $this->dom?->getElementsByTagName('dest')->item(0);
        if ($destNode instanceof DOMElement) {
            $this->destNome = $this->pSimpleGetValue($destNode, 'xNome');
            $this->destCnpj = $this->pSimpleGetValue($destNode, 'CNPJ');
            $this->destCpf = $this->pSimpleGetValue($destNode, 'CPF');
            $this->destIdOutros = $this->pSimpleGetValue($destNode, 'idOutros');
            $this->destIe = $this->pSimpleGetValue($destNode, 'IE');

            $ender = $destNode->getElementsByTagName('enderDest')->item(0);
            if ($ender instanceof DOMElement) {
                $this->destEndereco = $this->formatAddressWithoutCountry($ender);
            }
        }

        $acessante = $this->dom?->getElementsByTagName('acessante')->item(0);
        if ($acessante instanceof DOMElement) {
            $this->idAcesso = $this->pSimpleGetValue($acessante, 'idAcesso');
            $this->idCodCliente = $this->pSimpleGetValue($acessante, 'idCodCliente');
            $this->xNomeUC = $this->pSimpleGetValue($acessante, 'xNomeUC');
            $this->tpClasse = $this->pSimpleGetValue($acessante, 'tpClasse');
            $this->tpFase = $this->pSimpleGetValue($acessante, 'tpFase');
        }
    }

    protected function parseIdentificacaoEProtocolo(): void
    {
        $ide = $this->dom?->getElementsByTagName('ide')->item(0);
        if ($ide instanceof DOMElement) {
            $this->nNF = $this->pSimpleGetValue($ide, 'nNF');
            $this->serie = $this->pSimpleGetValue($ide, 'serie');
            $this->dhEmi = $this->pSimpleGetValue($ide, 'dhEmi');
            $this->tpAmb = $this->pSimpleGetValue($ide, 'tpAmb') ?: '1';
            $this->tpEmis = $this->pSimpleGetValue($ide, 'tpEmis') ?: '1';
        }

        $infProt = $this->dom?->getElementsByTagName('infProt')->item(0);
        if ($infProt instanceof DOMElement) {
            $this->nProt = $this->pSimpleGetValue($infProt, 'nProt');
            $this->dhRecbto = $this->pSimpleGetValue($infProt, 'dhRecbto');
            $this->chave = $this->pSimpleGetValue($infProt, 'chNF3e');
        }

        if ($this->chave === '') {
            $infNF3e = $this->dom?->getElementsByTagName('infNF3e')->item(0);
            if ($infNF3e instanceof DOMElement && $infNF3e->hasAttribute('Id')) {
                $this->chave = (string) preg_replace('/^NF3e/i', '', $infNF3e->getAttribute('Id'));
            }
        }

        $supl = $this->dom?->getElementsByTagName('infNF3eSupl')->item(0);
        if ($supl instanceof DOMElement) {
            $this->qrCodNF3e = $this->pSimpleGetValue($supl, 'qrCodNF3e');
            $urlChave = $this->pSimpleGetValue($supl, 'urlChave');
            if ($urlChave !== '') {
                $this->urlConsulta = $urlChave;
            } elseif ($this->qrCodNF3e !== '') {
                $parts = parse_url(htmlspecialchars_decode($this->qrCodNF3e));
                if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                    $this->urlConsulta = $parts['scheme'] . '://' . $parts['host'] . '/nf3e/consulta';
                }
            }
        }
    }

    protected function parseFatura(): void
    {
        $gFat = $this->dom?->getElementsByTagName('gFat')->item(0);
        if (!$gFat instanceof DOMElement) {
            return;
        }

        $this->competFat = $this->pSimpleGetValue($gFat, 'CompetFat');
        $this->dVencFat = $this->pSimpleGetValue($gFat, 'dVencFat');
        $this->dProxLeitura = $this->pSimpleGetValue($gFat, 'dProxLeitura');
        $this->nFat = $this->pSimpleGetValue($gFat, 'nFat');
        $this->codBarras = $this->pSimpleGetValue($gFat, 'codBarras');
        $this->codDebAuto = $this->pSimpleGetValue($gFat, 'codDebAuto');

        $gPix = $gFat->getElementsByTagName('gPIX')->item(0);
        if ($gPix instanceof DOMElement) {
            $this->urlPix = $this->pSimpleGetValue($gPix, 'urlQRCodePIX');
        }
    }

    protected function parseGrandezasEMedidores(): void
    {
        if ($this->dom === null) {
            return;
        }

        $grNodes = $this->dom->getElementsByTagName('gGrContrat');
        for ($i = 0; $i < $grNodes->length; $i++) {
            $node = $grNodes->item($i);
            if (!$node instanceof DOMElement) {
                continue;
            }
            $this->grandezasContratadas[] = [
                'nContrat' => $node->getAttribute('nContrat') ?: (string) ($i + 1),
                'tpGrContrat' => $this->translateTpGrContrat($this->pSimpleGetValue($node, 'tpGrContrat')),
                'tpPosTar' => $this->translatePosTar($this->pSimpleGetValue($node, 'tpPosTar')),
                'qUnidContrat' => $this->formatPtBr((float) $this->pSimpleGetValue($node, 'qUnidContrat'), 2),
            ];
        }

        $gMedMap = [];
        $medNodes = $this->dom->getElementsByTagName('gMed');
        for ($i = 0; $i < $medNodes->length; $i++) {
            $node = $medNodes->item($i);
            if (!$node instanceof DOMElement) {
                continue;
            }
            $nMed = $node->getAttribute('nMed') ?: (string) ($i + 1);
            $idMed = $this->pSimpleGetValue($node, 'idMedidor');
            $dAnt = $this->pSimpleGetValue($node, 'dMedAnt');
            $dAtu = $this->pSimpleGetValue($node, 'dMedAtu');

            if ($i === 0) {
                $this->dMedAnt = $dAnt;
                $this->dMedAtu = $dAtu;
                $this->diasFaturados = $this->calculateDaysBetween($dAnt, $dAtu);
            }

            $gMedMap[$nMed] = [
                'idMedidor' => $idMed,
                'dMedAnt' => $dAnt,
                'dMedAtu' => $dAtu,
            ];
        }

        $medicaoNodes = $this->dom->getElementsByTagName('gMedicao');
        for ($i = 0; $i < $medicaoNodes->length; $i++) {
            $medicao = $medicaoNodes->item($i);
            if (!$medicao instanceof DOMElement) {
                continue;
            }
            $nMed = $this->pSimpleGetValue($medicao, 'nMed');
            $medInfo = $gMedMap[$nMed] ?? ['idMedidor' => $nMed];
            $gMedida = $medicao->getElementsByTagName('gMedida')->item(0);
            if (!$gMedida instanceof DOMElement) {
                continue;
            }
            $this->medidores[] = [
                'medidor' => $medInfo['idMedidor'] ?: $nMed,
                'grandeza' => $this->translateTpGrMed($this->pSimpleGetValue($gMedida, 'tpGrMed')),
                'posto' => $this->translatePosTar($this->pSimpleGetValue($gMedida, 'cPosTarif')),
                'leituraAnt' => $this->formatPtBr((float) $this->pSimpleGetValue($gMedida, 'vMedAnt'), 2),
                'leituraAtu' => $this->formatPtBr((float) $this->pSimpleGetValue($gMedida, 'vMedAtu'), 2),
                'constante' => $this->formatPtBr((float) $this->pSimpleGetValue($gMedida, 'vConst'), 2),
                'medido' => $this->formatPtBr((float) $this->pSimpleGetValue($gMedida, 'vMed'), 2),
            ];
        }

        if ($this->medidores === [] && $gMedMap !== []) {
            foreach ($gMedMap as $nMed => $info) {
                $this->medidores[] = [
                    'medidor' => $info['idMedidor'] ?: (string) $nMed,
                    'grandeza' => 'Energia Ativa',
                    'posto' => '-',
                    'leituraAnt' => $this->formatDateBr($info['dMedAnt']),
                    'leituraAtu' => $this->formatDateBr($info['dMedAtu']),
                    'constante' => '1,00',
                    'medido' => '-',
                ];
            }
        }
    }

    protected function parseItens(): void
    {
        if ($this->dom === null) {
            return;
        }

        $detList = $this->dom->getElementsByTagName('det');
        for ($i = 0; $i < $detList->length; $i++) {
            $det = $detList->item($i);
            if (!$det instanceof DOMElement) {
                continue;
            }
            $prod = $det->getElementsByTagName('prod')->item(0);
            if (!$prod instanceof DOMElement) {
                continue;
            }

            $xProd = $this->pSimpleGetValue($prod, 'xProd');
            $indDevolucao = $prod->getElementsByTagName('indDevolucao')->item(0);
            $isDevolucao = $indDevolucao instanceof DOMElement;
            if ($isDevolucao) {
                $xProd .= ' (Devolução)';
            }

            $cClass = $this->pSimpleGetValue($prod, 'cClass');
            $isNegative = $this->isNegativeCClass($cClass) || $isDevolucao;

            $uMed = $this->translateUMed($this->pSimpleGetValue($prod, 'uMed'));
            $qFaturada = (float) $this->pSimpleGetValue($prod, 'qFaturada');
            $vItem = (float) $this->pSimpleGetValue($prod, 'vItem');
            $vProd = (float) $this->pSimpleGetValue($prod, 'vProd');

            if ($isNegative && $vProd > 0) {
                $vProd = -$vProd;
            }
            if ($isNegative && $vItem > 0) {
                $vItem = -$vItem;
            }

            $vTarif = 0.0;
            $gTarif = $det->getElementsByTagName('gTarif')->item(0);
            if ($gTarif instanceof DOMElement) {
                $vTarifAplic = $this->pSimpleGetValue($gTarif, 'vTarifAplic');
                $vTarifHom = $this->pSimpleGetValue($gTarif, 'vTarifHom');
                $vTarif = $vTarifAplic !== '' ? (float) $vTarifAplic : (float) $vTarifHom;
            }

            $vPisCofins = 0.0;
            $vBC = 0.0;
            $pICMS = 0.0;
            $vICMS = 0.0;

            $imposto = $det->getElementsByTagName('imposto')->item(0);
            if ($imposto instanceof DOMElement) {
                $pisEfet = $imposto->getElementsByTagName('PISEfet')->item(0);
                $cofinsEfet = $imposto->getElementsByTagName('COFINSEfet')->item(0);
                $pis = $imposto->getElementsByTagName('PIS')->item(0);
                $cofins = $imposto->getElementsByTagName('COFINS')->item(0);

                $vPisVal = $pisEfet instanceof DOMElement
                    ? (float) $this->pSimpleGetValue($pisEfet, 'vPISEfet')
                    : (float) $this->pSimpleGetValue($imposto, 'vPIS');
                $vCofinsVal = $cofinsEfet instanceof DOMElement
                    ? (float) $this->pSimpleGetValue($cofinsEfet, 'vCOFINSEfet')
                    : (float) $this->pSimpleGetValue($imposto, 'vCOFINS');

                $vPisCofins = $vPisVal + $vCofinsVal;

                if ($pisEfet instanceof DOMElement) {
                    $this->somaBasePis += (float) $this->pSimpleGetValue($pisEfet, 'vBCPISEfet');
                    $p = (float) $this->pSimpleGetValue($pisEfet, 'pPISEfet');
                    if ($p > 0) {
                        $this->aliquotaPis = $p;
                    }
                } elseif ($pis instanceof DOMElement) {
                    $this->somaBasePis += (float) $this->pSimpleGetValue($pis, 'vBC');
                    $p = (float) $this->pSimpleGetValue($pis, 'pPIS');
                    if ($p > 0) {
                        $this->aliquotaPis = $p;
                    }
                }

                if ($cofinsEfet instanceof DOMElement) {
                    $this->somaBaseCofins += (float) $this->pSimpleGetValue($cofinsEfet, 'vBCCOFINSEfet');
                    $p = (float) $this->pSimpleGetValue($cofinsEfet, 'pCOFINSEfet');
                    if ($p > 0) {
                        $this->aliquotaCofins = $p;
                    }
                } elseif ($cofins instanceof DOMElement) {
                    $this->somaBaseCofins += (float) $this->pSimpleGetValue($cofins, 'vBC');
                    $p = (float) $this->pSimpleGetValue($cofins, 'pCOFINS');
                    if ($p > 0) {
                        $this->aliquotaCofins = $p;
                    }
                }

                foreach (['ICMS00', 'ICMS10', 'ICMS20', 'ICMS40', 'ICMS51', 'ICMS60', 'ICMS90'] as $tag) {
                    $icmsNode = $imposto->getElementsByTagName($tag)->item(0);
                    if ($icmsNode instanceof DOMElement) {
                        $vBCVal = $this->pSimpleGetValue($icmsNode, 'vBC');
                        $vBC = $vBCVal !== '' ? (float) $vBCVal : (float) $this->pSimpleGetValue($icmsNode, 'vBCST');
                        $pICMS = (float) $this->pSimpleGetValue($icmsNode, 'pICMS') + (float) $this->pSimpleGetValue($icmsNode, 'pFCP');
                        $vICMS = (float) $this->pSimpleGetValue($icmsNode, 'vICMS') + (float) $this->pSimpleGetValue($icmsNode, 'vFCP');
                        break;
                    }
                }
            }

            $this->itens[] = [
                'xProd' => $xProd,
                'uMed' => $uMed,
                'qFaturada' => $qFaturada,
                'vItem' => $vItem,
                'vProd' => $vProd,
                'vPisCofins' => $vPisCofins,
                'vBC' => $vBC,
                'pICMS' => $pICMS,
                'vICMS' => $vICMS,
                'vTarif' => $vTarif,
            ];
        }
    }

    protected function parseTotais(): void
    {
        $totalNode = $this->dom?->getElementsByTagName('total')->item(0);
        if (!$totalNode instanceof DOMElement) {
            return;
        }

        $this->totalVProd = (float) $this->pSimpleGetValue($totalNode, 'vProd');
        $this->totalVNF = (float) $this->pSimpleGetValue($totalNode, 'vNF');

        $vPisEfet = $this->pSimpleGetValue($totalNode, 'vPISEfet');
        $vCofinsEfet = $this->pSimpleGetValue($totalNode, 'vCOFINSEfet');
        $this->totalVPIS = $vPisEfet !== '' ? (float) $vPisEfet : (float) $this->pSimpleGetValue($totalNode, 'vPIS');
        $this->totalVCOFINS = $vCofinsEfet !== '' ? (float) $vCofinsEfet : (float) $this->pSimpleGetValue($totalNode, 'vCOFINS');

        $icmsTot = $totalNode->getElementsByTagName('ICMSTot')->item(0);
        if ($icmsTot instanceof DOMElement) {
            $this->totalVBC = (float) $this->pSimpleGetValue($icmsTot, 'vBC');
            $this->totalVICMS = (float) $this->pSimpleGetValue($icmsTot, 'vICMS');
            $this->totalVFCP = (float) $this->pSimpleGetValue($icmsTot, 'vFCP');
        }

        $ibsCbsTot = $totalNode->getElementsByTagName('IBSCBSTot')->item(0);
        if ($ibsCbsTot instanceof DOMElement) {
            $this->hasIbsCbs = true;
            $this->totalVBCIBSCBS = (float) $this->pSimpleGetValue($ibsCbsTot, 'vBCIBSCBS');
            $gIbs = $ibsCbsTot->getElementsByTagName('gIBS')->item(0);
            $gCbs = $ibsCbsTot->getElementsByTagName('gCBS')->item(0);
            $this->totalVIBS = $gIbs instanceof DOMElement ? (float) $this->pSimpleGetValue($gIbs, 'vIBS') : 0.0;
            $this->totalVCBS = $gCbs instanceof DOMElement ? (float) $this->pSimpleGetValue($gCbs, 'vCBS') : 0.0;
        }
    }

    protected function parseHistoricoAneel(): void
    {
        $gAneel = $this->dom?->getElementsByTagName('gANEEL')->item(0);
        if (!$gAneel instanceof DOMElement) {
            return;
        }

        $histNodes = $gAneel->getElementsByTagName('gHistFat');
        for ($i = 0; $i < $histNodes->length; $i++) {
            $hist = $histNodes->item($i);
            if (!$hist instanceof DOMElement) {
                continue;
            }
            $titulo = $this->pSimpleGetValue($hist, 'xGrandFat') ?: 'HISTÓRICO DE CONSUMO';
            $meses = [];
            $grandNodes = $hist->getElementsByTagName('gGrandFat');
            for ($j = 0; $j < $grandNodes->length; $j++) {
                $g = $grandNodes->item($j);
                if (!$g instanceof DOMElement) {
                    continue;
                }
                $qtdDiasStr = $this->pSimpleGetValue($g, 'qtdDias');
                if ($this->diasFaturados === null && $qtdDiasStr !== '') {
                    $this->diasFaturados = (int) $qtdDiasStr;
                }
                $meses[] = [
                    'compet' => $this->formatCompetencia($this->pSimpleGetValue($g, 'CompetFat')),
                    'vFat' => $this->formatPtBr((float) $this->pSimpleGetValue($g, 'vFat'), 2),
                    'uMed' => $this->translateUMed($this->pSimpleGetValue($g, 'uMed')),
                    'qtdDias' => $qtdDiasStr,
                ];
            }

            if ($meses !== []) {
                $this->historicoAneel[] = [
                    'titulo' => $titulo,
                    'meses' => $meses,
                ];
            }
        }
    }

    protected function parseAdicionaisERespTec(): void
    {
        $infAdic = $this->dom?->getElementsByTagName('infAdic')->item(0);
        if ($infAdic instanceof DOMElement) {
            $this->infCpl = $this->pSimpleGetValue($infAdic, 'infCpl');
            $this->infAdFisco = $this->pSimpleGetValue($infAdic, 'infAdFisco');
        }

        $respTec = $this->dom?->getElementsByTagName('gRespTec')->item(0);
        if ($respTec instanceof DOMElement) {
            $this->respTec = [
                'cnpj' => $this->pSimpleGetValue($respTec, 'CNPJ'),
                'contato' => $this->pSimpleGetValue($respTec, 'xContato'),
                'email' => $this->pSimpleGetValue($respTec, 'email'),
                'fone' => $this->pSimpleGetValue($respTec, 'fone'),
            ];
        }
    }

    public function monta(string $orientacao = 'P', string $papel = 'A4', string $logoAlign = 'C'): void
    {
        $this->orientacao = $orientacao;
        $this->papel = $papel;
        $this->pageCount = 0;

        $this->pdf = new Pdf($this->orientacao, 'mm', $this->papel);
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->aliasNbPages();
        $this->addNewPage();

        $y = 6.0;
        $y = $this->drawDivisaoI($y);
        $y = $this->drawDivisaoII($y);
        $y = $this->drawDivisaoIII($y);
        $y = $this->drawDivisaoIV($y);
        $y = $this->drawDivisaoVeX($y);
        $y = $this->drawQuadroMedidores($y);
        $y = $this->drawDivisaoVIII($y);
        $y = $this->drawDivisaoIX($y);
        $this->drawDivisaoXI($y);
    }

    public function render(): string
    {
        if ($this->pdf === null) {
            $this->monta();
        }

        return (string) $this->pdf?->getPdf();
    }

    protected function addNewPage(): void
    {
        $this->pdf?->AddPage($this->orientacao, $this->papel);
        $this->pageCount++;
    }

    protected function ensureSpace(float $y, float $neededHeight): float
    {
        if ($y + $neededHeight > $this->hPrint) {
            $this->addNewPage();

            return 6.0;
        }

        return $y;
    }

    /**
     * Divisão I – Cabeçalho (Logo opcional, Título oficial, Emitente).
     */
    protected function drawDivisaoI(float $y): float
    {
        $x = $this->xMargin;
        $h = 24.0;
        $this->drawRect($x, $y, $this->wPrint, $h);

        $textX = $x + 2.0;
        $textW = $this->wPrint - 4.0;

        if ($this->logo !== '' && file_exists($this->logo)) {
            $this->pdf?->Image($this->logo, $x + 2.0, $y + 2.0, 30.0, 20.0);
            $textX = $x + 34.0;
            $textW = $this->wPrint - 36.0;
        }

        $this->drawText(
            $textX,
            $y + 1.5,
            $textW,
            4.5,
            'Documento Auxiliar da Nota Fiscal de Energia Elétrica Eletrônica',
            8.5,
            'B',
            'C',
        );
        $this->drawText($textX, $y + 6.5, $textW, 4.5, $this->emitNome, 9.0, 'B', 'L');
        $cnpjFmt = $this->formatDocument($this->emitCnpj);
        $this->drawText($textX, $y + 11.2, $textW, 4.0, "CNPJ: {$cnpjFmt}    IE: {$this->emitIe}", 7.5, '', 'L');
        $this->drawText($textX, $y + 15.2, $textW, 7.5, $this->emitEndereco, 7.0, '', 'L');

        return $y + $h + 1.5;
    }

    /**
     * Divisão II – Acessante / Destinatário, Faixa Destaque e Leituras.
     */
    protected function drawDivisaoII(float $y): float
    {
        $x = $this->xMargin;
        $hTop = 27.0;
        $wLeft = 128.0;
        $wRight = $this->wPrint - $wLeft;

        // Bloco Destinatário / Acessante (esquerda)
        $this->drawRect($x, $y, $wLeft, $hTop);
        $this->drawText($x + 2.0, $y + 1.0, $wLeft - 4.0, 4.0, 'DESTINATÁRIO / UNIDADE CONSUMIDORA', 7.0, 'B', 'L');
        $this->drawText($x + 2.0, $y + 5.0, $wLeft - 4.0, 4.0, $this->destNome, 8.0, 'B', 'L');

        $curY = $y + 9.0;
        if ($this->xNomeUC !== '' && strcasecmp($this->xNomeUC, $this->destNome) !== 0) {
            $this->drawText($x + 2.0, $curY, $wLeft - 4.0, 3.5, 'UC: ' . $this->xNomeUC, 7.0, '', 'L');
            $curY += 3.5;
        }

        $docLabel = $this->formatDestDocument();
        $iePart = $this->destIe !== '' ? "    IE: {$this->destIe}" : '';
        $this->drawText($x + 2.0, $curY, $wLeft - 4.0, 3.5, $docLabel . $iePart, 7.0, '', 'L');
        $curY += 3.8;
        $this->drawText($x + 2.0, $curY, $wLeft - 4.0, 6.5, $this->destEndereco, 6.8, '', 'L');

        $this->drawText(
            $x + 2.0,
            $y + $hTop - 4.2,
            $wLeft - 4.0,
            3.8,
            "Instalação / UC: {$this->idAcesso}    Cód. Cliente: {$this->idCodCliente}",
            7.0,
            'B',
            'L',
        );

        // Faixa destaque direita: REF, VENCIMENTO, TOTAL A PAGAR
        $boxH = $hTop / 3.0;
        $this->pdf?->SetFillColor(235, 242, 250);
        $this->drawRect($x + $wLeft, $y, $wRight, $boxH, true);
        $this->drawText($x + $wLeft + 1.0, $y + 1.0, $wRight - 2.0, 3.5, 'REF: MÊS/ANO', 6.5, 'B', 'C');
        $this->drawText($x + $wLeft + 1.0, $y + 4.3, $wRight - 2.0, 4.0, $this->formatCompetencia($this->competFat), 8.5, 'B', 'C');

        $this->drawRect($x + $wLeft, $y + $boxH, $wRight, $boxH, true);
        $this->drawText($x + $wLeft + 1.0, $y + $boxH + 1.0, $wRight - 2.0, 3.5, 'VENCIMENTO', 6.5, 'B', 'C');
        $this->drawText($x + $wLeft + 1.0, $y + $boxH + 4.3, $wRight - 2.0, 4.0, $this->formatDateBr($this->dVencFat), 8.5, 'B', 'C');

        $this->drawRect($x + $wLeft, $y + ($boxH * 2), $wRight, $boxH, true);
        $this->drawText($x + $wLeft + 1.0, $y + ($boxH * 2) + 1.0, $wRight - 2.0, 3.5, 'TOTAL A PAGAR', 6.5, 'B', 'C');
        $this->drawText(
            $x + $wLeft + 1.0,
            $y + ($boxH * 2) + 4.3,
            $wRight - 2.0,
            4.0,
            'R$ ' . $this->formatPtBr($this->totalVNF, 2),
            9.0,
            'B',
            'C',
        );

        // Linha técnica: Classificação, Fase, Leituras, Dias Faturados, Próxima Leitura
        $ySub = $y + $hTop;
        $hSub = 9.0;
        $cols = [
            ['w' => 42.0, 'label' => 'CLASSIFICAÇÃO', 'val' => $this->translateTpClasse($this->tpClasse)],
            ['w' => 30.0, 'label' => 'FORNECIMENTO / FASE', 'val' => $this->translateTpFase($this->tpFase)],
            ['w' => 32.0, 'label' => 'LEITURA ANTERIOR', 'val' => $this->formatDateBr($this->dMedAnt)],
            ['w' => 32.0, 'label' => 'LEITURA ATUAL', 'val' => $this->formatDateBr($this->dMedAtu)],
            ['w' => 28.0, 'label' => 'Nº DIAS FATURADOS', 'val' => $this->diasFaturados !== null ? (string) $this->diasFaturados : '-'],
            ['w' => 34.0, 'label' => 'PRÓXIMA LEITURA', 'val' => $this->formatDateBr($this->dProxLeitura)],
        ];

        $cx = $x;
        foreach ($cols as $col) {
            $this->drawRect($cx, $ySub, $col['w'], $hSub);
            $this->drawText($cx + 1.0, $ySub + 0.8, $col['w'] - 2.0, 3.2, $col['label'], 5.8, 'B', 'C');
            $this->drawText($cx + 1.0, $ySub + 4.2, $col['w'] - 2.0, 4.0, $col['val'] ?: '-', 7.2, '', 'C');
            $cx += $col['w'];
        }

        return $ySub + $hSub + 1.5;
    }

    /**
     * Divisão III – Identificação, Consulta, Chave em 11 blocos, QR Code (>= 25x25 mm) e Protocolo.
     */
    protected function drawDivisaoIII(float $y): float
    {
        $x = $this->xMargin;
        $h = 30.0;
        $this->drawRect($x, $y, $this->wPrint, $h);

        // QR Code (25x25 mm com margem segura >= 10% interna no PNG gerado com margin=4)
        $qrSize = 25.0;
        $qrX = $x + 2.5;
        $qrY = $y + 2.5;
        if ($this->qrCodNF3e !== '') {
            $this->renderQrCode($this->qrCodNF3e, $qrX, $qrY, $qrSize);
        } else {
            $this->drawRect($qrX, $qrY, $qrSize, $qrSize);
            $this->drawText($qrX, $qrY + 10.0, $qrSize, 5.0, 'QR CODE', 6.5, 'B', 'C');
        }

        $infoX = $x + 30.0;
        $infoW = $this->wPrint - 32.0;

        $emiDate = $this->formatDateBr(substr($this->dhEmi, 0, 10));
        $headerLine = "NOTA FISCAL Nº: {$this->nNF}    SÉRIE: {$this->serie}    DATA DE EMISSÃO: {$emiDate}";
        if ($this->nFat !== '') {
            $headerLine .= "    Nº FATURA: {$this->nFat}";
        }
        $this->drawText($infoX, $y + 2.0, $infoW, 4.5, $headerLine, 7.8, 'B', 'L');

        $this->drawText(
            $infoX,
            $y + 7.2,
            $infoW,
            3.8,
            'Consulte pela Chave de Acesso em: ' . $this->urlConsulta,
            6.8,
            '',
            'L',
        );

        $chaveBlocos = $this->formatChave11Blocos($this->chave);
        $this->drawText($infoX, $y + 11.8, $infoW, 5.0, $chaveBlocos, 8.2, 'B', 'L');

        // Protocolo ou Contingência
        if ($this->isContingencia()) {
            $this->drawText($infoX, $y + 18.2, $infoW, 4.5, 'EMITIDO EM CONTINGÊNCIA', 8.5, 'B', 'L');
            $this->drawText($infoX, $y + 23.0, $infoW, 4.5, 'Pendente de autorização', 7.8, 'B', 'L');
        } elseif ($this->nProt === '') {
            $this->drawText($infoX, $y + 19.5, $infoW, 5.0, 'SEM VALOR FISCAL / NÃO PROTOCOLADO', 8.0, 'B', 'L');
        } else {
            $dhRec = $this->formatDateTimeBr($this->dhRecbto);
            $protoLine = 'Protocolo de autorização: ' . $this->nProt . ($dhRec !== '' ? ' - ' . $dhRec : '');
            $this->drawText($infoX, $y + 19.5, $infoW, 5.0, $protoLine, 7.5, 'B', 'L');
        }

        return $y + $h + 1.5;
    }

    /**
     * Divisão IV – Tabela multi-página NFdet com as 10 colunas obrigatórias do MOC 1.00a.
     */
    protected function drawDivisaoIV(float $y): float
    {
        $y = $this->ensureSpace($y, 18.0);
        $y = $this->drawItemsTableHeader($y);

        $widths = [54.0, 11.0, 15.0, 17.0, 19.0, 17.0, 18.0, 12.0, 17.0, 18.0];
        $sumVProd = 0.0;
        $sumPisCofins = 0.0;
        $sumVBC = 0.0;
        $sumVICMS = 0.0;

        foreach ($this->itens as $item) {
            $xProd = (string) $item['xProd'];
            $numLines = max(1, (int) $this->pGetNumLines($xProd, $widths[0] - 1.5, ['font' => $this->fontePadrao, 'size' => 6.3, 'style' => '']));
            $rowH = max(5.0, $numLines * 3.3 + 1.2);

            if ($y + $rowH > $this->hPrint - 10.0) {
                $this->addNewPage();
                $y = 6.0;
                $y = $this->drawItemsTableHeader($y);
            }

            $sumVProd += (float) $item['vProd'];
            $sumPisCofins += (float) $item['vPisCofins'];
            $sumVBC += (float) $item['vBC'];
            $sumVICMS += (float) $item['vICMS'];

            $values = [
                [$xProd, 'L'],
                [(string) $item['uMed'], 'C'],
                [$this->formatPtBr((float) $item['qFaturada'], 2), 'R'],
                [$this->formatPtBr((float) $item['vItem'], 4), 'R'],
                [$this->formatPtBr((float) $item['vProd'], 2), 'R'],
                [$this->formatPtBr((float) $item['vPisCofins'], 2), 'R'],
                [$this->formatPtBr((float) $item['vBC'], 2), 'R'],
                [$this->formatPtBr((float) $item['pICMS'], 2), 'R'],
                [$this->formatPtBr((float) $item['vICMS'], 2), 'R'],
                [$this->formatPtBr((float) $item['vTarif'], 5), 'R'],
            ];

            $cx = $this->xMargin;
            foreach ($values as $idx => [$text, $align]) {
                $w = $widths[$idx];
                $this->drawRect($cx, $y, $w, $rowH);
                $this->drawText($cx + 0.7, $y + 0.8, $w - 1.4, $rowH - 1.2, $text, 6.2, '', $align);
                $cx += $w;
            }

            $y += $rowH;
        }

        // Linha totalizadora TOTAL
        $totalH = 5.5;
        if ($y + $totalH > $this->hPrint - 8.0) {
            $this->addNewPage();
            $y = 6.0;
            $y = $this->drawItemsTableHeader($y);
        }

        $totalValor = $this->totalVProd != 0.0 ? $this->totalVProd : $sumVProd;
        $totalPisCof = ($this->totalVPIS + $this->totalVCOFINS) != 0.0
            ? ($this->totalVPIS + $this->totalVCOFINS)
            : $sumPisCofins;
        $totalBc = $this->totalVBC != 0.0 ? $this->totalVBC : $sumVBC;
        $totalIcms = ($this->totalVICMS + $this->totalVFCP) != 0.0
            ? ($this->totalVICMS + $this->totalVFCP)
            : $sumVICMS;

        $this->pdf?->SetFillColor(240, 240, 240);
        $totalCells = [
            ['TOTAL', 'L'],
            ['', 'C'],
            ['', 'R'],
            ['', 'R'],
            [$this->formatPtBr($totalValor, 2), 'R'],
            [$this->formatPtBr($totalPisCof, 2), 'R'],
            [$this->formatPtBr($totalBc, 2), 'R'],
            ['', 'R'],
            [$this->formatPtBr($totalIcms, 2), 'R'],
            ['', 'R'],
        ];

        $cx = $this->xMargin;
        foreach ($totalCells as $idx => [$text, $align]) {
            $w = $widths[$idx];
            $this->drawRect($cx, $y, $w, $totalH, true);
            $this->drawText($cx + 0.7, $y + 1.0, $w - 1.4, $totalH - 1.5, $text, 6.5, 'B', $align);
            $cx += $w;
        }

        return $y + $totalH + 2.0;
    }

    protected function drawItemsTableHeader(float $y): float
    {
        $headers = [
            ['Itens da Fatura', 54.0, 'L'],
            ['Unid.', 11.0, 'C'],
            ['Quant.', 15.0, 'R'],
            ['Preço Unit. R$', 17.0, 'R'],
            ['Valor R$', 19.0, 'R'],
            ['PIS/COFINS R$', 17.0, 'R'],
            ['Base Calc. ICMS', 18.0, 'R'],
            ['Alíquota %', 12.0, 'R'],
            ['ICMS R$', 17.0, 'R'],
            ['Tarifa unit. R$', 18.0, 'R'],
        ];

        $h = 7.0;
        $this->pdf?->SetFillColor(230, 236, 244);
        $cx = $this->xMargin;
        foreach ($headers as [$label, $w, $align]) {
            $this->drawRect($cx, $y, $w, $h, true);
            $this->drawText($cx + 0.5, $y + 0.8, $w - 1.0, $h - 1.0, $label, 5.8, 'B', $align);
            $cx += $w;
        }

        return $y + $h;
    }

    /**
     * Divisão V (Tributos: PIS, COFINS, IBS, CBS) + Divisão X (Grupo A: GRANDEZAS CONTRATADAS | Grupo B: HISTÓRICO DE CONSUMO).
     */
    protected function drawDivisaoVeX(float $y): float
    {
        $tribRows = [
            ['PIS', $this->formatPtBr($this->somaBasePis, 2), $this->formatPtBr($this->aliquotaPis, 2) . '%', $this->formatPtBr($this->totalVPIS, 2)],
            ['COFINS', $this->formatPtBr($this->somaBaseCofins, 2), $this->formatPtBr($this->aliquotaCofins, 2) . '%', $this->formatPtBr($this->totalVCOFINS, 2)],
        ];
        if ($this->hasIbsCbs) {
            $pIbs = $this->totalVBCIBSCBS > 0 ? ($this->totalVIBS / $this->totalVBCIBSCBS) * 100 : 0.0;
            $pCbs = $this->totalVBCIBSCBS > 0 ? ($this->totalVCBS / $this->totalVBCIBSCBS) * 100 : 0.0;
            $tribRows[] = ['IBS', $this->formatPtBr($this->totalVBCIBSCBS, 2), $this->formatPtBr($pIbs, 2) . '%', $this->formatPtBr($this->totalVIBS, 2)];
            $tribRows[] = ['CBS', $this->formatPtBr($this->totalVBCIBSCBS, 2), $this->formatPtBr($pCbs, 2) . '%', $this->formatPtBr($this->totalVCBS, 2)];
        }

        $rightRowCount = $this->isGrupoA()
            ? count($this->grandezasContratadas)
            : min(4, isset($this->historicoAneel[0]['meses']) ? count($this->historicoAneel[0]['meses']) : 1);

        $rowsNeeded = max(count($tribRows), max(1, $rightRowCount));
        $blockH = 9.0 + ($rowsNeeded * 4.5);
        $y = $this->ensureSpace($y, $blockH + 2.0);

        $x = $this->xMargin;
        $wLeft = 96.0;
        $wRight = $this->wPrint - $wLeft - 2.0;

        // Divisão V – Tributos (esquerda)
        $this->pdf?->SetFillColor(230, 236, 244);
        $this->drawRect($x, $y, $wLeft, 4.5, true);
        $this->drawText($x + 1.0, $y + 0.8, $wLeft - 2.0, 3.5, 'TRIBUTOS', 6.5, 'B', 'C');

        $tCols = [22.0, 28.0, 20.0, 26.0];
        $tHeaders = ['Tributo', 'Base Cálc. (R$)', 'Alíquota', 'Valor (R$)'];
        $cx = $x;
        foreach ($tHeaders as $i => $lbl) {
            $this->drawRect($cx, $y + 4.5, $tCols[$i], 4.5);
            $this->drawText($cx + 0.5, $y + 5.2, $tCols[$i] - 1.0, 3.5, $lbl, 6.0, 'B', $i === 0 ? 'L' : 'R');
            $cx += $tCols[$i];
        }

        $ry = $y + 9.0;
        foreach ($tribRows as $row) {
            $cx = $x;
            foreach ($row as $i => $val) {
                $this->drawRect($cx, $ry, $tCols[$i], 4.5);
                $this->drawText($cx + 0.5, $ry + 0.8, $tCols[$i] - 1.0, 3.5, $val, 6.2, '', $i === 0 ? 'L' : 'R');
                $cx += $tCols[$i];
            }
            $ry += 4.5;
        }

        // Divisão X – Grupo A vs Grupo B (direita)
        $rx = $x + $wLeft + 2.0;
        $this->pdf?->SetFillColor(230, 236, 244);
        $this->drawRect($rx, $y, $wRight, 4.5, true);

        if ($this->isGrupoA()) {
            $this->drawText($rx + 1.0, $y + 0.8, $wRight - 2.0, 3.5, 'GRANDEZAS CONTRATADAS', 6.5, 'B', 'C');
            $gCols = [16.0, 30.0, 28.0, 26.0];
            $gHeaders = ['Contr.', 'Grandeza', 'Posto', 'Contratada'];
            $cx = $rx;
            foreach ($gHeaders as $i => $lbl) {
                $this->drawRect($cx, $y + 4.5, $gCols[$i], 4.5);
                $this->drawText($cx + 0.5, $y + 5.2, $gCols[$i] - 1.0, 3.5, $lbl, 6.0, 'B', $i === 3 ? 'R' : 'L');
                $cx += $gCols[$i];
            }
            $gy = $y + 9.0;
            foreach ($this->grandezasContratadas as $gr) {
                $vals = [$gr['nContrat'], $gr['tpGrContrat'], $gr['tpPosTar'], $gr['qUnidContrat']];
                $cx = $rx;
                foreach ($vals as $i => $val) {
                    $this->drawRect($cx, $gy, $gCols[$i], 4.5);
                    $this->drawText($cx + 0.5, $gy + 0.8, $gCols[$i] - 1.0, 3.5, $val, 6.2, '', $i === 3 ? 'R' : 'L');
                    $cx += $gCols[$i];
                }
                $gy += 4.5;
            }
        } else {
            $this->drawText($rx + 1.0, $y + 0.8, $wRight - 2.0, 3.5, 'HISTÓRICO DE CONSUMO', 6.5, 'B', 'C');
            $bCols = [26.0, 34.0, 20.0, 20.0];
            $bHeaders = ['Mês/Ano', 'Consumo', 'Unid.', 'Dias'];
            $cx = $rx;
            foreach ($bHeaders as $i => $lbl) {
                $this->drawRect($cx, $y + 4.5, $bCols[$i], 4.5);
                $this->drawText($cx + 0.5, $y + 5.2, $bCols[$i] - 1.0, 3.5, $lbl, 6.0, 'B', $i === 1 ? 'R' : 'C');
                $cx += $bCols[$i];
            }
            $meses = $this->historicoAneel[0]['meses'] ?? [];
            $gy = $y + 9.0;
            if ($meses === []) {
                $this->drawRect($rx, $gy, $wRight, 4.5);
                $this->drawText($rx + 1.0, $gy + 0.8, $wRight - 2.0, 3.5, 'Não informado', 6.2, '', 'C');
            } else {
                foreach (array_slice($meses, 0, 4) as $m) {
                    $vals = [$m['compet'], $m['vFat'], $m['uMed'], $m['qtdDias']];
                    $cx = $rx;
                    foreach ($vals as $i => $val) {
                        $this->drawRect($cx, $gy, $bCols[$i], 4.5);
                        $this->drawText($cx + 0.5, $gy + 0.8, $bCols[$i] - 1.0, 3.5, (string) $val, 6.2, '', $i === 1 ? 'R' : 'C');
                        $cx += $bCols[$i];
                    }
                    $gy += 4.5;
                }
            }
        }

        return $y + $blockH + 2.0;
    }

    /**
     * Quadro de Medidores (`gMed` + `gMedicao/gMedida`).
     */
    protected function drawQuadroMedidores(float $y): float
    {
        if ($this->medidores === []) {
            return $y;
        }

        $hNeeded = 9.0 + (count($this->medidores) * 4.5);
        $y = $this->ensureSpace($y, $hNeeded + 2.0);

        $x = $this->xMargin;
        $this->pdf?->SetFillColor(230, 236, 244);
        $this->drawRect($x, $y, $this->wPrint, 4.5, true);
        $this->drawText($x + 1.0, $y + 0.8, $this->wPrint - 2.0, 3.5, 'DADOS DA MEDIÇÃO', 6.5, 'B', 'C');

        $cols = [32.0, 38.0, 26.0, 26.0, 26.0, 22.0, 28.0];
        $headers = ['Medidor', 'Grandeza', 'Posto', 'Leit. Anterior', 'Leit. Atual', 'Constante', 'Medido'];
        $cx = $x;
        foreach ($headers as $i => $lbl) {
            $this->drawRect($cx, $y + 4.5, $cols[$i], 4.5);
            $this->drawText($cx + 0.5, $y + 5.2, $cols[$i] - 1.0, 3.5, $lbl, 6.0, 'B', $i >= 3 ? 'R' : 'L');
            $cx += $cols[$i];
        }

        $my = $y + 9.0;
        foreach ($this->medidores as $med) {
            $vals = [
                $med['medidor'],
                $med['grandeza'],
                $med['posto'],
                $med['leituraAnt'],
                $med['leituraAtu'],
                $med['constante'],
                $med['medido'],
            ];
            $cx = $x;
            foreach ($vals as $i => $val) {
                $this->drawRect($cx, $my, $cols[$i], 4.5);
                $this->drawText($cx + 0.5, $my + 0.8, $cols[$i] - 1.0, 3.5, $val, 6.2, '', $i >= 3 ? 'R' : 'L');
                $cx += $cols[$i];
            }
            $my += 4.5;
        }

        return $my + 2.0;
    }

    /**
     * Divisão VIII – Reservado ao Fisco (com aviso obrigatório de homologação quando tpAmb == 2).
     */
    protected function drawDivisaoVIII(float $y): float
    {
        $lines = [];
        if ($this->isHomologacao()) {
            $lines[] = 'EMITIDO EM AMBIENTE DE HOMOLOGAÇÃO – SEM VALOR FISCAL';
        }
        if ($this->infAdFisco !== '') {
            $lines[] = $this->infAdFisco;
        }

        $body = $lines !== [] ? implode("\n", $lines) : '';
        $numLines = $body !== '' ? max(1, (int) $this->pGetNumLines($body, $this->wPrint - 4.0, ['font' => $this->fontePadrao, 'size' => 7.0, 'style' => 'B'])) : 1;
        $h = max(10.0, 5.0 + ($numLines * 3.8));
        $y = $this->ensureSpace($y, $h + 2.0);

        $x = $this->xMargin;
        $this->drawRect($x, $y, $this->wPrint, $h);
        $this->drawText($x + 1.5, $y + 0.8, $this->wPrint - 3.0, 3.5, 'RESERVADO AO FISCO', 6.5, 'B', 'L');

        if ($body !== '') {
            $align = $this->isHomologacao() ? 'C' : 'L';
            $style = $this->isHomologacao() ? 'B' : '';
            $this->drawText($x + 1.5, $y + 4.5, $this->wPrint - 3.0, $h - 5.0, $body, 7.0, $style, $align);
        }

        return $y + $h + 1.5;
    }

    /**
     * Divisão IX – Mensagens do Contribuinte (`infCpl`).
     */
    protected function drawDivisaoIX(float $y): float
    {
        $text = $this->infCpl;
        $numLines = $text !== '' ? max(1, (int) $this->pGetNumLines($text, $this->wPrint - 4.0, ['font' => $this->fontePadrao, 'size' => 6.8, 'style' => ''])) : 1;
        $h = max(10.0, 5.0 + ($numLines * 3.5));
        $y = $this->ensureSpace($y, $h + 2.0);

        $x = $this->xMargin;
        $this->drawRect($x, $y, $this->wPrint, $h);
        $this->drawText($x + 1.5, $y + 0.8, $this->wPrint - 3.0, 3.5, 'INFORMAÇÕES COMPLEMENTARES / MENSAGENS DO CONTRIBUINTE', 6.5, 'B', 'L');
        if ($text !== '') {
            $this->drawText($x + 1.5, $y + 4.5, $this->wPrint - 3.0, $h - 5.0, $text, 6.8, '', 'L');
        }

        return $y + $h + 1.5;
    }

    /**
     * Divisão XI – Histórico ANEEL (`gANEEL/gHistFat`), Pagamento (`codBarras`, `codDebAuto`, `urlQRCodePIX`) e `gRespTec`.
     */
    protected function drawDivisaoXI(float $y): float
    {
        $x = $this->xMargin;

        // Histórico ANEEL
        foreach ($this->historicoAneel as $bloco) {
            /** @var list<array<string, string>> $meses */
            $meses = $bloco['meses'];
            $hBloco = 9.0 + (count($meses) * 4.2);
            $y = $this->ensureSpace($y, min($hBloco, 25.0));

            $this->pdf?->SetFillColor(230, 236, 244);
            $this->drawRect($x, $y, $this->wPrint, 4.5, true);
            $this->drawText($x + 1.0, $y + 0.8, $this->wPrint - 2.0, 3.5, 'HISTÓRICO ANEEL – ' . (string) $bloco['titulo'], 6.5, 'B', 'C');

            $cols = [45.0, 65.0, 44.0, 44.0];
            $headers = ['Competência', 'Valor Faturado', 'Unidade', 'Dias'];
            $cx = $x;
            foreach ($headers as $i => $lbl) {
                $this->drawRect($cx, $y + 4.5, $cols[$i], 4.2);
                $this->drawText($cx + 0.5, $y + 5.1, $cols[$i] - 1.0, 3.2, $lbl, 6.0, 'B', $i === 1 ? 'R' : 'C');
                $cx += $cols[$i];
            }
            $hy = $y + 8.7;

            foreach ($meses as $m) {
                if ($hy + 4.2 > $this->hPrint - 6.0) {
                    $this->addNewPage();
                    $hy = 6.0;
                }
                $vals = [$m['compet'], $m['vFat'], $m['uMed'], $m['qtdDias']];
                $cx = $x;
                foreach ($vals as $i => $val) {
                    $this->drawRect($cx, $hy, $cols[$i], 4.2);
                    $this->drawText($cx + 0.5, $hy + 0.6, $cols[$i] - 1.0, 3.2, $val, 6.2, '', $i === 1 ? 'R' : 'C');
                    $cx += $cols[$i];
                }
                $hy += 4.2;
            }
            $y = $hy + 2.0;
        }

        // Bloco de Pagamento (Código de Barras, Débito Automático, QR Code PIX)
        $payH = 26.0;
        $respH = $this->respTec !== null ? 7.0 : 0.0;
        $y = $this->ensureSpace($y, $payH + $respH + 2.0);

        $wDeb = 48.0;
        $wBar = 114.0;
        $wPix = $this->wPrint - $wDeb - $wBar;

        // Débito Automático / Fatura
        $this->drawRect($x, $y, $wDeb, $payH);
        $this->drawText($x + 1.5, $y + 1.0, $wDeb - 3.0, 3.5, 'DADOS DE PAGAMENTO', 6.5, 'B', 'L');
        $debText = $this->codDebAuto !== '' ? "Débito Automático:\n{$this->codDebAuto}" : 'Forma: Fatura / Código de Barras';
        $this->drawText($x + 1.5, $y + 5.5, $wDeb - 3.0, 10.0, $debText, 6.5, '', 'L');
        if ($this->nFat !== '') {
            $this->drawText($x + 1.5, $y + 16.5, $wDeb - 3.0, 4.0, 'Fatura: ' . $this->nFat, 6.5, 'B', 'L');
        }

        // Código de Barras
        $barX = $x + $wDeb;
        $this->drawRect($barX, $y, $wBar, $payH);
        $this->drawText($barX + 1.5, $y + 1.0, $wBar - 3.0, 3.5, 'CÓDIGO DE BARRAS', 6.5, 'B', 'C');
        if ($this->codBarras !== '') {
            $cleanBarcode = (string) preg_replace('/[^0-9]/', '', $this->codBarras);
            if ($cleanBarcode !== '' && $this->pdf !== null) {
                try {
                    $this->pdf->SetFillColor(0, 0, 0);
                    $this->pdf->code128($barX + 4.0, $y + 6.0, $cleanBarcode, $wBar - 8.0, 11.0);
                    $this->pdf->SetFillColor(255, 255, 255);
                } catch (\Throwable) {
                    $this->pdf->SetFillColor(255, 255, 255);
                }
            }
            $this->drawText($barX + 1.5, $y + 18.5, $wBar - 3.0, 5.0, $this->codBarras, 6.5, 'B', 'C');
        } else {
            $this->drawText($barX + 1.5, $y + 11.0, $wBar - 3.0, 4.5, '-- SEM CÓDIGO DE BARRAS --', 6.8, '', 'C');
        }

        // QR Code PIX
        $pixX = $barX + $wBar;
        $this->drawRect($pixX, $y, $wPix, $payH);
        $this->drawText($pixX + 1.0, $y + 0.8, $wPix - 2.0, 3.2, 'PAGUE COM PIX', 6.0, 'B', 'C');
        if ($this->urlPix !== '') {
            $this->renderQrCode($this->urlPix, $pixX + (($wPix - 20.0) / 2.0), $y + 4.5, 20.0);
        } else {
            $this->drawText($pixX + 1.0, $y + 11.0, $wPix - 2.0, 6.0, "PIX\nNÃO DISPONÍVEL", 6.2, '', 'C');
        }

        $y += $payH + 1.5;

        // Responsável Técnico (`gRespTec`)
        if ($this->respTec !== null) {
            $this->drawRect($x, $y, $this->wPrint, 6.0);
            $rtParts = array_filter([
                $this->respTec['contato'] !== '' ? 'Resp. Técnico: ' . $this->respTec['contato'] : '',
                $this->respTec['cnpj'] !== '' ? 'CNPJ: ' . $this->formatDocument($this->respTec['cnpj']) : '',
                $this->respTec['email'] !== '' ? 'E-mail: ' . $this->respTec['email'] : '',
                $this->respTec['fone'] !== '' ? 'Fone: ' . $this->respTec['fone'] : '',
            ]);
            $this->drawText($x + 1.5, $y + 1.2, $this->wPrint - 3.0, 4.0, implode('  |  ', $rtParts), 6.0, '', 'C');
            $y += 6.5;
        }

        return $y;
    }

    protected function renderQrCode(string $payload, float $x, float $y, float $sizeMm): void
    {
        $qrPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('danf3e_qr_', true) . '.png';
        try {
            require_once __DIR__ . '/../Legacy/QRCode/qrlib.php';
            // Quiet zone >= 10% (margin 4 modules)
            \QRCode::png(htmlspecialchars_decode($payload), $qrPath, 'M', 4, 4);
            if (file_exists($qrPath)) {
                $this->pdf?->Image($qrPath, $x, $y, $sizeMm, $sizeMm, 'PNG');
            }
        } finally {
            if (file_exists($qrPath)) {
                @unlink($qrPath);
            }
        }
    }

    protected function drawRect(float $x, float $y, float $w, float $h, bool $fill = false): void
    {
        $this->pdf?->SetDrawColor(80, 80, 80);
        $this->pdf?->SetLineWidth(0.2);
        $this->pdf?->Rect($x, $y, $w, $h, $fill ? 'DF' : 'D');
    }

    protected function drawText(
        float $x,
        float $y,
        float $w,
        float $h,
        string $text,
        float $size = 7.0,
        string $style = '',
        string $align = 'L',
    ): void {
        if ($this->pdf === null) {
            return;
        }
        $encoded = (string) iconv('UTF-8', 'ISO-8859-1//TRANSLIT', trim($text));
        $this->pdf->SetFont($this->fontePadrao, $style, $size);
        $this->pdf->SetXY($x, $y);
        $lineH = max(2.8, $size * 0.44);
        if ($h <= $lineH + 1.2 && !str_contains($encoded, "\n")) {
            $this->pdf->Cell($w, $h, $encoded, 0, 0, $align);
        } else {
            $this->pdf->MultiCell($w, $lineH, $encoded, 0, $align);
        }
    }

    protected function formatAddressWithoutCountry(DOMElement $ender): string
    {
        $lgr = $this->pSimpleGetValue($ender, 'xLgr');
        $nro = $this->pSimpleGetValue($ender, 'nro');
        $cpl = $this->pSimpleGetValue($ender, 'xCpl');
        $bairro = $this->pSimpleGetValue($ender, 'xBairro');
        $mun = $this->pSimpleGetValue($ender, 'xMun');
        $uf = $this->pSimpleGetValue($ender, 'UF');
        $cep = $this->pSimpleGetValue($ender, 'CEP');

        $street = trim($lgr . ($nro !== '' ? ', ' . $nro : '') . ($cpl !== '' ? ' - ' . $cpl : ''));
        $city = trim($bairro . ($mun !== '' ? ' - ' . $mun : '') . ($uf !== '' ? '/' . $uf : ''));
        $cepFmt = strlen($cep) === 8 ? 'CEP: ' . substr($cep, 0, 5) . '-' . substr($cep, 5) : ($cep !== '' ? 'CEP: ' . $cep : '');

        return implode(' - ', array_filter([$street, $city, $cepFmt]));
    }

    protected function formatDestDocument(): string
    {
        if ($this->destCnpj !== '') {
            return 'CNPJ: ' . $this->formatDocument($this->destCnpj);
        }
        if ($this->destCpf !== '') {
            return 'CPF: ' . $this->formatDocument($this->destCpf);
        }
        if ($this->destIdOutros !== '') {
            return 'ID Outros: ' . $this->destIdOutros;
        }

        return 'Documento: -';
    }

    protected function formatDocument(string $doc): string
    {
        $digits = (string) preg_replace('/\D/', '', $doc);
        if (strlen($digits) === 14) {
            return substr($digits, 0, 2) . '.' . substr($digits, 2, 3) . '.' . substr($digits, 5, 3)
                . '/' . substr($digits, 8, 4) . '-' . substr($digits, 12, 2);
        }
        if (strlen($digits) === 11) {
            return substr($digits, 0, 3) . '.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3)
                . '-' . substr($digits, 9, 2);
        }

        return $doc;
    }

    protected function formatChave11Blocos(string $chave): string
    {
        $digits = (string) preg_replace('/\D/', '', $chave);
        if (strlen($digits) === 44) {
            return implode(' ', str_split($digits, 4));
        }

        return $chave;
    }

    protected function formatCompetencia(string $compet): string
    {
        $digits = (string) preg_replace('/\D/', '', $compet);
        if (strlen($digits) === 6) {
            return substr($digits, 4, 2) . '/' . substr($digits, 0, 4);
        }

        return $compet;
    }

    protected function formatDateBr(string $date): string
    {
        $clean = substr(trim($date), 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m) === 1) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return $date;
    }

    protected function formatDateTimeBr(string $dateTime): string
    {
        if (trim($dateTime) === '') {
            return '';
        }
        try {
            return (new DateTimeImmutable($dateTime))->format('d/m/Y H:i:s');
        } catch (Exception) {
            return $dateTime;
        }
    }

    protected function formatPtBr(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    protected function calculateDaysBetween(string $start, string $end): ?int
    {
        if ($start === '' || $end === '') {
            return null;
        }
        try {
            $d1 = new DateTimeImmutable(substr($start, 0, 10));
            $d2 = new DateTimeImmutable(substr($end, 0, 10));

            return abs((int) $d1->diff($d2)->days);
        } catch (Exception) {
            return null;
        }
    }

    protected function isNegativeCClass(string $cClass): bool
    {
        $clean = trim($cClass);

        return str_starts_with($clean, '05') || str_starts_with($clean, '07');
    }

    protected function translateTpClasse(string $code): string
    {
        return match ($code) {
            '01' => 'Comercial',
            '02' => 'Consumo Próprio',
            '03' => 'Iluminação Pública',
            '04' => 'Industrial',
            '05' => 'Poder Público',
            '06' => 'Residencial',
            '07' => 'Rural',
            '08' => 'Serviço Público',
            default => $code ?: '-',
        };
    }

    protected function translateTpFase(string $code): string
    {
        return match ($code) {
            '1' => 'Monofásico',
            '2' => 'Bifásico',
            '3' => 'Trifásico',
            default => $code ?: '-',
        };
    }

    protected function translateUMed(string $code): string
    {
        return match ($code) {
            '1' => 'kWh',
            '2' => 'kW',
            '3' => 'kVArh',
            '4' => 'kVAr',
            '5' => 'UN',
            default => $code ?: 'UN',
        };
    }

    protected function translateTpGrContrat(string $code): string
    {
        return match ($code) {
            '1' => 'Demanda Contratada',
            '2' => 'Montante de Uso (MUSD)',
            '3' => 'Energia Contratada',
            default => $code ?: '-',
        };
    }

    protected function translateTpGrMed(string $code): string
    {
        return match ($code) {
            '01' => 'Energia Ativa',
            '02' => 'Energia Reativa',
            '03' => 'Demanda Ativa',
            '04' => 'Demanda Reativa',
            '05' => 'Energia Injetada',
            default => $code ?: '-',
        };
    }

    protected function translatePosTar(string $code): string
    {
        return match ($code) {
            '0' => 'Único',
            '1' => 'Ponta',
            '2' => 'Fora Ponta',
            '3' => 'Intermediário',
            '4' => 'Reservado',
            default => $code ?: '-',
        };
    }
}
