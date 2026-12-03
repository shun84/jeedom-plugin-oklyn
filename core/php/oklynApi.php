<?php

/**
 * API publique Oklyn : https://api.oklyn.fr/public/v1, jeton dans l'en-tête X-API-TOKEN.
 * {deviceId} = « my » : le boîtier associé au jeton.
 * Chaque réponse est contrôlée (code HTTP, JSON, champ « error ») : une erreur lève une exception
 * au lieu d'écrire une valeur vide.
 */
class oklynApi
{
    const URL = 'https://api.oklyn.fr/public/v1';
    const TIMEOUT = 15;

    private $_apiToken;
    private $_url;

    /** $_url ne change que pour les tests (configuration cachée « apiurl »). */
    public function __construct($apiToken, $_url = '')
    {
        $this->_apiToken = trim((string) $apiToken);
        $this->_url = $_url !== '' ? rtrim($_url, '/') : self::URL;
    }

    /** {pump: on|off|auto, status: on|off, changed_at} */
    public function getPump(): array
    {
        return $this->request('GET', '/device/my/pump');
    }

    /** $_aux : aux ou aux2. {aux: on|off, enabled, mode, name, status, changed_at} */
    public function getAux(string $_aux): array
    {
        return $this->request('GET', '/device/my/' . self::checkAux($_aux));
    }

    /** $_type : air, water, ph, orp ou salt. {recorded, value, status: normal|warning|danger|null} */
    public function getData(string $_type): array
    {
        if (!in_array($_type, array('air', 'water', 'ph', 'orp', 'salt'), true)) {
            throw new Exception(__('Mesure inconnue', __FILE__) . ' : ' . $_type);
        }
        return $this->request('GET', '/device/my/data/' . $_type);
    }

    /** $_mode : on, off ou auto */
    public function setPump(string $_mode): array
    {
        if (!in_array($_mode, array('on', 'off', 'auto'), true)) {
            throw new Exception(__('Mode de pompe inconnu', __FILE__));
        }
        return $this->request('PUT', '/device/my/pump', array('pump' => $_mode));
    }

    /** $_state : on ou off */
    public function setAux(string $_aux, string $_state): array
    {
        if (!in_array($_state, array('on', 'off'), true)) {
            throw new Exception(__('État d\'auxiliaire inconnu', __FILE__));
        }
        return $this->request('PUT', '/device/my/' . self::checkAux($_aux), array('aux' => $_state));
    }

    private static function checkAux(string $_aux): string
    {
        if (!in_array($_aux, array('aux', 'aux2'), true)) {
            throw new Exception(__('Auxiliaire inconnu', __FILE__));
        }
        return $_aux;
    }

    private function request(string $_method, string $_path, ?array $_body = null): array
    {
        if ($this->_apiToken === '') {
            throw new Exception(__('Clé API Oklyn manquante (configuration du plugin)', __FILE__));
        }
        $curl = curl_init($this->_url . $_path);
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST => $_method,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json', 'X-API-TOKEN: ' . $this->_apiToken),
        );
        if ($_body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($_body);
        }
        curl_setopt_array($curl, $options);
        $raw = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($raw === false) {
            throw new Exception(__('API Oklyn injoignable', __FILE__) . ' : ' . $error);
        }
        $json = json_decode((string) $raw, true);
        if (is_array($json) && !empty($json['error'])) {
            $message = isset($json['formatted_error']) && is_string($json['formatted_error']) ? $json['formatted_error'] : (is_string($json['error']) ? $json['error'] : '');
            throw new Exception(__('Oklyn a refusé la demande', __FILE__) . ($message !== '' ? ' : ' . $message : ' (HTTP ' . $code . ')'));
        }
        if ($code == 401 || $code == 403) {
            throw new Exception(__('Clé API Oklyn refusée', __FILE__) . ' (HTTP ' . $code . ')');
        }
        if ($code < 200 || $code >= 300) {
            throw new Exception(__('Erreur de l\'API Oklyn', __FILE__) . ' (HTTP ' . $code . ')');
        }
        if (!is_array($json)) {
            throw new Exception(__('Réponse illisible de l\'API Oklyn', __FILE__));
        }
        return $json;
    }
}
