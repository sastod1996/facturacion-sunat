<?php

namespace App\Http\Controllers;

use App\Services\SunatServices;
use Greenter\Report\XmlUtils;
use Illuminate\Http\Request;
use Greenter\Report\Util;
use Luecano\NumeroALetras\NumeroALetras;
class FacturacionController extends Controller
{
    public function Prueba(Request $request){

        $request->validate([
            'company' => 'required|array',
            'company.address' => 'required|array',
            'client' => 'required|array',
            'details' => 'required|array',
            'details.*' => 'required|array'
        ]);
        $data = $request->all();
        $this->setTotales($data);
        $this->setLengeds($data);
        // return response()->json([
        //     'data_enviada' => $request->all(),
        //     'data_procesada' => $data
        // ], 200);
        // $see = require __DIR__.'/config.php';
        $sunat = new SunatServices();

        $company = "model compañia";
        $see = $sunat->getSee($company);
        $invoice = $sunat->getInvoice($data);
        $result = $see->send($invoice);

        //para hashear el xml
        $xml = $see->getFactory()->getLastXml();
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
        $hash = $xpath->query('//ds:DigestValue')->item(0)->nodeValue;
        
            $response = [
                'xml' => $see->getFactory()->getLastXml(),
                'hash' => $hash,
                'sunatResponse' => $sunat->sunatReponse($result),
            ];

        return response()->json($response, 200);
        // Guardar XML firmado digitalmente.
        file_put_contents($invoice->getName().'.xml',
                        $see->getFactory()->getLastXml());

        
    }
    public function setTotales(&$data){

        $details = collect($data['details']);
        $data['mtoOperGravadas'] = $details->where('tipAfeIgv', 10)->sum('mtoValorVenta');
        $data['mtoOperExoneradas'] = $details->where('tipAfeIgv', 20)->sum('mtoValorVenta');
        $data['mtoOperInafectas'] = $details->where('tipAfeIgv', 30)->sum('mtoValorVenta');
        $data['mtoOperGratuitas'] = $details->whereNotIn('tipAfeIgv', [10,20,30])->sum('mtoValorVenta');
        // $data['mtoOperExportacion'] = $details->where('tipAfeIgv', 40)->sum('mtoValorVenta');

        $data['mtoIGV'] = $details->whereIn('tipAfeIgv',[10,20,30])->sum('igv');
        $data['mtoIGVGratuitas'] = $details->whereNotIn('tipAfeIgv',[10,20,30])->sum('igv');
        $data['icbper'] = $details->sum(callback: 'icbper');
        $data['totalImpuestos'] =  $data['mtoIGV'] + $data['icbper'];

        $data['valorVenta'] = $details->whereIn('tipAfeIgv',[10,20,30])->sum('mtoValorVenta');
        $data['subTotal'] = $data['valorVenta'] + $data['totalImpuestos'];
        $data['mtoImpVenta'] = floor($data['subTotal']*10)/10;

        $data['redondeo'] = $data['mtoImpVenta'] - $data['subTotal'];
    }

    public function setLengeds(&$data){
        $formatter = new NumeroALetras();

        $data['legends'] = [
            [
                'code' => '1000',
                'value' => $formatter->toInvoice($data['mtoImpVenta'],2, 'SOLES')
            ]
        ];
    }
    public function xml(Request $request){
        $request->validate([
            'company' => 'required|array',
            'company.address' => 'required|array',
            'client' => 'required|array',
            'details' => 'required|array',
            'details.*' => 'required|array'
        ]);
        $data = $request->all();
        $this->setTotales($data);
        $this->setLengeds($data);

        $sunat = new SunatServices();
        $company = "model compañia";
        $see = $sunat->getSee($company);
        $invoice = $sunat->getInvoice($data);

        $response['xml'] = $see->getXmlSigned($invoice);
        $response['hash'] = (new XmlUtils())->getHashSign($response['xml']);

        return response()->json($response, 200);
    }

    public function pdf(Request $request){
        $request->validate([
            'company' => 'required|array',
            'company.address' => 'required|array',
            'client' => 'required|array',
            'details' => 'required|array',
            'details.*' => 'required|array'
        ]);
        $data = $request->all();
        $this->setTotales($data);
        $this->setLengeds($data);

        $sunat = new SunatServices();
        $invoice = $sunat->getInvoice($data);

        $sunat->generatePdfReport($invoice);
        return $sunat->getHtmlReport($invoice);

    }
}
