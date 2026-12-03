<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/* * ***************************Includes********************************* */
require_once __DIR__  . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../../core/php/oklynApi.php';

class oklyn extends eqLogic {
    /* *************************Attributs****************************** */
    public static $_widgetPossibility = ['custom' => true, 'custom::layout' => false];

    /** La clé API est chiffrée dans la base Jeedom. */
    public static $_encryptConfigKey = ['apicle'];

    protected const PACKOKLYN = [
        'AUCUN' => 'aucun',
        'PHSEUL' => 'phseul',
        'PHREDOX' => 'phredox',
        'PHREDOXSALT' => 'phredoxsalt'
    ];

    /** États calculés par Oklyn pour le pH, le redox et le sel. */
    const STATES = ['normal' => 'Normal', 'warning' => 'Attention', 'danger' => 'Danger'];

    /* ***********************Methode static*************************** */

    public static function api(): oklynApi
    {
        return new oklynApi(config::byKey('apicle', 'oklyn'), (string) config::byKey('apiurl', 'oklyn', ''));
    }

    /** Chaque minute : pompe et auxiliaires configurés (2 à 3 appels). */
    public static function cron(): void
    {
        foreach (eqLogic::byType('oklyn', true) as $eqLogic) {
            $eqLogic->refreshOklyn(false);
        }
    }

    /** Toutes les 30 minutes : mesures du pack, puis pompe et auxiliaires. */
    public static function cron30(): void
    {
        foreach (eqLogic::byType('oklyn', true) as $eqLogic) {
            $eqLogic->refreshOklyn(true);
        }
    }

    /* *********************Méthodes d'instance************************* */

    public function hasMeasure(string $_type): bool
    {
        $pack = $this->getConfiguration('packoklyn');
        switch ($_type) {
            case 'ph':
                return in_array($pack, [self::PACKOKLYN['PHSEUL'], self::PACKOKLYN['PHREDOX'], self::PACKOKLYN['PHREDOXSALT']], true);
            case 'orp':
                return in_array($pack, [self::PACKOKLYN['PHREDOX'], self::PACKOKLYN['PHREDOXSALT']], true);
            case 'salt':
                return $pack === self::PACKOKLYN['PHREDOXSALT'];
        }
        return true;
    }

    public function hasAux(string $_aux): bool
    {
        $value = $this->getConfiguration($_aux == 'aux2' ? 'auxiliairesecond' : 'auxiliaire');
        return $value !== '' && $value !== 'aucun';
    }

    /**
     * Lit l'API ; en cas d'échec, « Connecté » passe à 0 et les dernières valeurs sont gardées.
     * Retourne true si la lecture a réussi.
     */
    public function refreshOklyn(bool $_measures = true): bool
    {
        try {
            $api = self::api();
            if ($_measures) {
                $this->readMeasures($api);
            }
            $this->readPump($api);
            foreach (['aux', 'aux2'] as $aux) {
                if ($this->hasAux($aux)) {
                    $this->readAux($api, $aux);
                }
            }
        } catch (Throwable $e) {
            if ($this->getCache('offline', 0) != 1) {
                log::add('oklyn', 'warning', $this->getHumanName() . ' : ' . $e->getMessage());
                $this->setCache('offline', 1);
            }
            $this->checkAndUpdateCmd('online', 0);
            return false;
        }
        if ($this->getCache('offline', 0) == 1) {
            log::add('oklyn', 'info', $this->getHumanName() . ' : ' . __('API Oklyn de nouveau joignable', __FILE__));
            $this->setCache('offline', 0);
        }
        $this->checkAndUpdateCmd('online', 1);
        return true;
    }

    /** Compatibilité : ancien nom de la lecture complète. */
    public function updateOklyn(): void
    {
        $this->refreshOklyn(true);
    }

    private function readMeasures(oklynApi $api): void
    {
        $air = $api->getData('air');
        if (isset($air['value']) && is_numeric($air['value'])) {
            $this->checkAndUpdateCmd('air', round((float) $air['value'], 1));
        }
        if (!empty($air['recorded'])) {
            // L'API donne l'heure en UTC : affichage à l'heure de Jeedom
            $date = new DateTime($air['recorded']);
            $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $this->checkAndUpdateCmd('dateair', $date->format('d/m/Y \à H:i'));
        }
        $water = $api->getData('water');
        if (isset($water['value']) && is_numeric($water['value'])) {
            $this->checkAndUpdateCmd('water', round((float) $water['value'], 1));
        }
        foreach (['ph' => 2, 'orp' => 0, 'salt' => 1] as $type => $decimals) {
            if (!$this->hasMeasure($type)) {
                continue;
            }
            $data = $api->getData($type);
            if (isset($data['value']) && is_numeric($data['value'])) {
                $this->checkAndUpdateCmd($type, round((float) $data['value'], $decimals));
            }
            if (isset($data['status']) && isset(self::STATES[$data['status']])) {
                $this->checkAndUpdateCmd($type . 'state', self::STATES[$data['status']]);
            }
        }
    }

    private function readPump(oklynApi $api): void
    {
        $pump = $api->getPump();
        if (isset($pump['pump']) && is_string($pump['pump'])) {
            $this->checkAndUpdateCmd('pompe', $pump['pump']);
        }
        if (isset($pump['status']) && is_string($pump['status'])) {
            $this->checkAndUpdateCmd('pompestatus', $pump['status']);
        }
    }

    private function readAux(oklynApi $api, string $_aux): void
    {
        $aux = $api->getAux($_aux);
        if (isset($aux['aux']) && is_string($aux['aux'])) {
            $this->checkAndUpdateCmd($_aux == 'aux2' ? 'auxsecond' : 'aux', $aux['aux']);
        }
        // Nom donné dans l'application Oklyn, pour le widget
        if (isset($aux['name']) && is_string($aux['name'])) {
            $this->setCache($_aux . 'name', mb_substr($aux['name'], 0, 40));
        }
    }

    /** Ordre à l'API, journalisé, puis relecture de la pompe et des auxiliaires. */
    public function order(string $_label, callable $_send): void
    {
        log::add('oklyn', 'info', $this->getHumanName() . ' : ' . $_label);
        $_send(self::api());
        $this->refreshOklyn(false);
    }

    /**
     * @throws Exception
     */
    public function preInsert(): void
    {
        if (config::byKey('apicle', 'oklyn') == '') {
            throw new Exception(__('Veuillez renseigner la clé API dans la configuration du plugin', __FILE__));
        }
    }

    /**
     * @throws Exception
     */
    public function preUpdate(): void
    {
        if ($this->getConfiguration('packoklyn') == '') {
            throw new Exception(__('Veuillez sélectionner le pack acheté chez Oklyn', __FILE__));
        }
        if ($this->getConfiguration('auxiliaire') == '') {
            throw new Exception(__('Veuillez indiquer si vous utilisez un auxiliaire', __FILE__));
        }
        if ($this->getConfiguration('auxiliairesecond') == '') {
            throw new Exception(__('Veuillez indiquer si vous utilisez un auxiliaire 2', __FILE__));
        }
    }

    /** Crée une commande absente ; une commande existante garde son nom et ses réglages. */
    private function ensureCmd(string $logicalId, string $name, string $type, string $subType, array $options = []): oklynCmd
    {
        $cmd = $this->getCmd(null, $logicalId);
        if (is_object($cmd)) {
            return $cmd;
        }
        $cmd = new oklynCmd();
        $cmd->setName($name);
        $cmd->setLogicalId($logicalId);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setType($type);
        $cmd->setSubType($subType);
        $cmd->setGeneric_type($options['generic'] ?? ($type == 'info' ? 'GENERIC_INFO' : 'GENERIC_ACTION'));
        if (isset($options['unit'])) {
            $cmd->setUnite($options['unit']);
        }
        if (isset($options['history'])) {
            $cmd->setIsHistorized($options['history']);
        }
        if (isset($options['visible'])) {
            $cmd->setIsVisible($options['visible']);
        }
        if (isset($options['value'])) {
            $cmd->setValue($options['value']->getId());
        }
        $cmd->save();
        return $cmd;
    }

    /**
     * @throws Exception
     */
    public function postSave(): void
    {
        $this->ensureCmd('online', 'Connecté', 'info', 'binary', ['history' => 1]);
        $this->ensureCmd('air', 'Air', 'info', 'numeric', ['unit' => '°C', 'history' => 1, 'generic' => 'TEMPERATURE']);
        $this->ensureCmd('dateair', 'Date Air', 'info', 'string');
        $this->ensureCmd('water', 'Eau', 'info', 'numeric', ['unit' => '°C', 'history' => 1, 'generic' => 'TEMPERATURE']);
        foreach (['ph' => ['Ph', 'pH'], 'orp' => ['Orp', 'mV'], 'salt' => ['Sel', 'g/L']] as $type => $def) {
            if ($this->hasMeasure($type)) {
                $this->ensureCmd($type, $def[0], 'info', 'numeric', ['unit' => $def[1], 'history' => 1]);
                $this->ensureCmd($type . 'state', 'État ' . $def[0], 'info', 'string', ['history' => 1]);
            }
        }
        $pump = $this->ensureCmd('pompe', 'Pompe', 'info', 'string');
        $this->ensureCmd('pompestatus', 'Pompe status', 'info', 'string', ['history' => 1]);
        $this->ensureCmd('pompeoff', 'Off', 'action', 'other', ['value' => $pump]);
        $this->ensureCmd('pompeon', 'On', 'action', 'other', ['value' => $pump]);
        $this->ensureCmd('pompeauto', 'Auto', 'action', 'other', ['value' => $pump]);
        // Auxiliaires : commandes créées seulement s'ils sont utilisés
        if ($this->hasAux('aux')) {
            $aux = $this->ensureCmd('aux', 'Auxiliaire', 'info', 'string');
            $this->ensureCmd('auxoff', 'Aux Off', 'action', 'other', ['value' => $aux]);
            $this->ensureCmd('auxon', 'Aux On', 'action', 'other', ['value' => $aux]);
        }
        if ($this->hasAux('aux2')) {
            $aux2 = $this->ensureCmd('auxsecond', 'Auxiliaire 2', 'info', 'string');
            $this->ensureCmd('auxsecondoff', 'Aux 2 Off', 'action', 'other', ['value' => $aux2]);
            $this->ensureCmd('auxsecondon', 'Aux 2 On', 'action', 'other', ['value' => $aux2]);
        }
        if ($this->getIsEnable() == 1) {
            $this->refreshOklyn(true);
        }
    }

    /** Widget : températures, mesures avec l'état Oklyn, filtration, auxiliaires. */
    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        $version = jeedom::versionAlias($_version);
        $data = [
            'info' => [],
            'actions' => [],
            'measures' => ['ph' => $this->hasMeasure('ph'), 'orp' => $this->hasMeasure('orp'), 'salt' => $this->hasMeasure('salt')],
            'aux' => [],
            'mobile' => $version == 'mobile'
        ];
        foreach ($this->getCmd('info') as $cmd) {
            $data['info'][$cmd->getLogicalId()] = ['id' => intval($cmd->getId()), 'value' => $cmd->execCmd(), 'history' => $cmd->getIsHistorized() == 1];
        }
        foreach (['aux' => 'auxiliaire', 'aux2' => 'auxiliairesecond'] as $aux => $config) {
            if ($this->hasAux($aux)) {
                $data['aux'][$aux] = ['type' => $this->getConfiguration($config), 'name' => (string) $this->getCache($aux . 'name', '')];
            }
        }
        // Boutons seulement pour un utilisateur autorisé à exécuter
        if ($this->hasRight('x')) {
            foreach (['pompeon', 'pompeoff', 'pompeauto', 'auxon', 'auxoff', 'auxsecondon', 'auxsecondoff'] as $logicalId) {
                $cmd = $this->getCmd('action', $logicalId);
                if (is_object($cmd)) {
                    $data['actions'][$logicalId] = intval($cmd->getId());
                }
            }
        }
        $id = 'oklynW' . $this->getId() . '_' . mt_rand();
        $replace['#cmd#'] = '<div class="okw" id="' . $id . '"></div><script>' . file_get_contents(__DIR__ . '/../../desktop/js/widget.js')
            . "\noklynWidget.init(" . json_encode($id) . ', ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>';
        $replace['#eqLogic_class#'] = 'eqLogic_layout_default';
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
    }
}

class oklynCmd extends cmd {
    public static $_widgetPossibility = ['custom' => false];

    /** Ordres : [libellé, fonction de l'API, paramètres] */
    const ORDERS = [
        'pompeon' => ['filtration en marche forcée', 'setPump', ['on']],
        'pompeoff' => ['filtration à l\'arrêt forcé', 'setPump', ['off']],
        'pompeauto' => ['filtration en automatique', 'setPump', ['auto']],
        'auxon' => ['allumage de l\'auxiliaire', 'setAux', ['aux', 'on']],
        'auxoff' => ['arrêt de l\'auxiliaire', 'setAux', ['aux', 'off']],
        'auxsecondon' => ['allumage de l\'auxiliaire 2', 'setAux', ['aux2', 'on']],
        'auxsecondoff' => ['arrêt de l\'auxiliaire 2', 'setAux', ['aux2', 'off']],
    ];

    /**
     * @throws Exception
     */
    public function execute($_options = []): void
    {
        $logicalId = $this->getLogicalId();
        if ($logicalId == 'refresh') {
            $this->getEqLogic()->refreshOklyn(true);
            return;
        }
        if (!isset(self::ORDERS[$logicalId])) {
            return;
        }
        list($label, $method, $args) = self::ORDERS[$logicalId];
        $this->getEqLogic()->order($label, function (oklynApi $api) use ($method, $args) {
            $api->$method(...$args);
        });
    }
}
