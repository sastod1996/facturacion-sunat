<?php

namespace App\Services;

use DateTime;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\SaleDetail;
use Greenter\Report\HtmlReport;
use Greenter\Report\PdfReport;
use Greenter\Report\Resolver\DefaultTemplateResolver;
use Greenter\See;
use Greenter\Ws\Services\SunatEndpoints;
use Illuminate\Support\Facades\Storage;

class SunatServices
{
    public function getSee($company){
        $certificate =file_get_contents(public_path('storage/LLAMAPECERTIFICADODEMO20602806023_cert_out.pem'));
        $see = new See();
        $see-> setCertificate($certificate);
        $see->setService(SunatEndpoints::FE_BETA);
        $see->setClaveSOL('20000000001', 'MODDATOS', 'moddatos');

        return $see;
    }

    public function getInvoice($data){
        // Venta
        return (new Invoice())
            ->setUblVersion('2.1')
            ->setTipoOperacion($data['tipoOperacion'] ?? null) // Venta - Catalog. 51
            ->setTipoDoc($data['tipoDoc'] ?? null) // Factura - Catalog. 01 
            ->setSerie($data['serie'] ?? null)
            ->setCorrelativo($data['correlativo'] ?? null)
            ->setFechaEmision(new DateTime($data['fechaEmision'] ?? null)) // Zona horaria: Lima
            ->setFormaPago(new FormaPagoContado()) // FormaPago: Contado
            ->setTipoMoneda($data['tipoMoneda'] ?? null) // Sol - Catalog. 02
            ->setCompany($this->getCompany($data['company']))
            ->setClient($this->getCliente($data['client']))

            //MtoOperacion
            ->setMtoOperGravadas($data['mtoOperGravadas'])
            ->setMtoOperExoneradas($data['mtoOperExoneradas'])
            ->setMtoOperInafectas($data['mtoOperInafectas'])
            ->setMtoOperGratuitas($data['mtoOperGratuitas'])

            //Impuestos
            ->setMtoIGV($data['mtoIGV'])
            ->setMtoIGVGratuitas($data['mtoIGVGratuitas'])
            ->setIcbper($data['icbper'])
            ->setTotalImpuestos($data['totalImpuestos'])

            //Totales
            ->setValorVenta($data['valorVenta'])
            ->setSubTotal($data['subTotal'])
            ->setRedondeo($data['redondeo'])
            ->setMtoImpVenta($data['mtoImpVenta'])

            //Productos
            ->setDetails($this->getDetails($data['details']))
            //Leyendas
            ->setLegends($this->getLegends($data['legends']));
    }
    public function getCompany($company){
        return (new Company())
            ->setRuc($company['ruc'] ?? null)
            ->setRazonSocial($company['razonSocial'] ?? null)
            ->setNombreComercial($company['nombreComercial'] ?? null)
            ->setAddress($this->getAddress($company['address']));

    }
    public function getCliente($client){
        // Cliente
        return (new Client())
            ->setTipoDoc($client['tipoDoc'] ?? null)
            ->setNumDoc($client['numDoc'] ?? null)
            ->setRznSocial($client['rznSocial'] ?? null);
    }
    public function getAddress($address){
        // Emisor
        return (new Address())
            ->setUbigueo($address['ubigueo'] ?? null)
            ->setDepartamento($address['departamento'] ?? null)
            ->setProvincia($address['provincia'] ?? null)
            ->setDistrito($address['distrito'] ?? null)
            ->setUrbanizacion($address['urbanizacion'] ?? null)
            ->setDireccion($address['direccion'] ?? null)
            ->setCodLocal($address['codLocal'] ?? null); // Codigo de establecimiento asignado por SUNAT, 0000 por defecto.
    }
    public function getDetails($details)
    {
        $items = [];

        foreach ($details as $detail) {

            $saleDetail = (new SaleDetail())
                ->setTipAfeIgv($detail['tipAfeIgv'] ?? null)
                ->setCodProducto($detail['codProducto'] ?? null)
                ->setUnidad($detail['unidad'] ?? null)
                ->setDescripcion($detail['descripcion'] ?? null)
                ->setCantidad($detail['cantidad'] ?? null)
                ->setMtoValorUnitario($detail['mtoValorUnitario'] ?? null)
                ->setMtoValorVenta($detail['mtoValorVenta'] ?? null)
                ->setMtoBaseIgv($detail['mtoBaseIgv'] ?? null)
                ->setPorcentajeIgv($detail['porcentajeIgv'] ?? null)
                ->setIgv($detail['igv'] ?? null)
                ->setTotalImpuestos($detail['totalImpuesto'] ?? null)
                ->setFactorIcbper($detail['factorIcbper'] ?? null)
                ->setIcbper($detail['icbper'] ?? null)
                ->setMtoPrecioUnitario($detail['mtoPreciounitario'] ?? null);



            $items[] = $saleDetail;
        }

        return $items;
    }

    public function getLegends($legends){
        foreach($legends as $legend){
            $green_legends[] = (new Legend())
                ->setCode($legend['code'] ?? null)
                ->setValue($legend['value'] ?? null);

        }
        return $green_legends;
    }

    //Response and reports
    public function sunatReponse($result){

        $response['success'] = $result->isSuccess();
        // Verificamos que la conexión con SUNAT fue exitosa.
        if (!$result->isSuccess()) {
            // Mostrar error al conectarse a SUNAT.
            $response['error'] = [
                'code' => $result->getError()->getCode(),
                'message' => $result->getError()->getMessage()
            ];
            // echo 'Codigo Error: '.$result->getError()->getCode();
            // echo 'Mensaje Error: '.$result->getError()->getMessage();
            return $response;
        }
        //guarda el CDR
        $response['cdrZip'] = base64_encode($result->getCdrZip());

        $cdr = $result->getCdrResponse();

        $response['cdrResponse'] =[
            'code' => (int)$cdr->getCode(),
            'description' => $cdr->getDescription(),
            'notes' => $cdr->getNotes()
        ];

        return $response;
        // $code = (int)$cdr->getCode();

        // if ($code === 0) {
        //     echo 'ESTADO: ACEPTADA'.PHP_EOL;
        //     if (count($cdr->getNotes()) > 0) {
        //         echo 'OBSERVACIONES:'.PHP_EOL;
        //         // Corregir estas observaciones en siguientes emisiones.
        //         var_dump($cdr->getNotes());
        //     }  
        // } else if ($code >= 2000 && $code <= 3999) {
        //     echo 'ESTADO: RECHAZADA'.PHP_EOL;
        // } else {
        //     /* Esto no debería darse, pero si ocurre, es un CDR inválido que debería tratarse como un error-excepción. */
        //     /*code: 0100 a 1999 */
        //     echo 'Excepción';
        // }
        // echo $cdr->getDescription().PHP_EOL;
    }

    public function getHtmlReport($invoice){
        $report = new HtmlReport();

        $resolver = new DefaultTemplateResolver();

        $report->setTemplate($resolver->getTemplate($invoice));

        $params = [
            'system' => [
                'logo' => file_get_contents('storage/logo_grobdi.png'), // Logo de Empresa
                'hash' => 'qqnr2dN4p/HmaEA/CJuVGo7dv5g=', // Valor Resumen 
            ],
            'user' => [
                'header'     => 'Telf: <b>(01) 999856856</b>', // Texto que se ubica debajo de la dirección de empresa
                'extras'     => [
                    // Leyendas adicionales
                    ['name' => 'CONDICION DE PAGO', 'value' => 'EFECTIVO'],
                    ['name' => 'VENDEDOR'         , 'value' => 'SAUL ASTO DIAZ'],
                ],
                'footer' => '<p>Nro Resolucion: <b>155-2017</b></p>'
            ]
        ];

        return $report->render($invoice, $params);

    }
    public function generatePdfReport($invoice){
        $htmlReport = new HtmlReport();

        $resolver = new DefaultTemplateResolver();
        $htmlReport->setTemplate($resolver->getTemplate($invoice));

        $report = new PdfReport($htmlReport);
        $report->setOptions( [
            'no-outline',
            'viewport-size' => '1280x1024',
            'page-width' => '21cm',
            'page-height' => '29.7cm',
        ]);
        $report->setBinPath(env('WKHTMLTOPDF_PATH'));
        $params = [
            'system' => [
                'logo' => file_get_contents('storage/logo_grobdi.png'), // Logo de Empresa
                'hash' => 'qqnr2dN4p/HmaEA/CJuVGo7dv5g=', // Valor Resumen 
            ],
            'user' => [
                'header'     => 'Telf: <b>(01) 999856856</b>', // Texto que se ubica debajo de la dirección de empresa
                'extras'     => [
                    // Leyendas adicionales
                    ['name' => 'CONDICION DE PAGO', 'value' => 'tarjetazo'],
                    ['name' => 'VENDEDOR'         , 'value' => 'EL PAPI DEL SYSGROB'],
                ],
                'footer' => '<p>Nro Resolucion: <b>3232323</b></p>'
            ]
        ];
        $pdf = $report->render($invoice, $params);

        if ($pdf === null) {
            $error = $report->getExporter()->getError();
            echo 'Error: '.$error;
            return;
        }

        // file_put_contents('invoice.pdf', $pdf);
        Storage::put('invoices/'.$invoice->getName().'.pdf',$pdf);
    }
}