<?php

namespace DazzaDev\SifenSender\Enums;

/**
 * SIFEN web services (MT §9) and their paths.
 */
enum Services: string
{
    case RECEIVE = '/de/ws/sync/recibe.wsdl';
    case RECEIVE_BATCH = '/de/ws/async/recibe-lote.wsdl';
    case BATCH_RESULT = '/de/ws/consultas/consulta-lote.wsdl';
    case SEARCH = '/de/ws/consultas/consulta.wsdl';
    case SEARCH_RUC = '/de/ws/consultas/consulta-ruc.wsdl';
    case EVENT = '/de/ws/eventos/evento.wsdl';

    /**
     * Full URL of the service in an environment
     */
    public function url(Environments $environment): string
    {
        return $environment->baseUrl().$this->value;
    }
}
