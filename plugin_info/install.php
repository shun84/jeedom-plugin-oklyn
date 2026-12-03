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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';


function oklyn_install() {

}

function oklyn_update() {
    // Clé API : réenregistrée pour être chiffrée (une clé déjà chiffrée est relue en clair puis rechiffrée)
    $key = config::byKey('apicle', 'oklyn');
    if ($key != '') {
        config::save('apicle', $key, 'oklyn');
    }
    foreach (oklyn::byType('oklyn') as $oklyn){
        if($oklyn->getConfiguration('auxiliairesecond') == ''){
            $oklyn->setConfiguration('auxiliairesecond', 'aucun');
        }
        // Anciennes commandes d'avant 2024. « pompestatus » n'est plus supprimée : elle l'était
        // à chaque mise à jour puis recréée, ce qui effaçait son historique.
        foreach (['datewater', 'saltstatus', 'saltdate', 'orpstatus', 'orpdate', 'phstatus', 'phdate', 'auxstatus', 'auxsecondstatus'] as $logicalId) {
            $cmd = $oklyn->getCmd(null, $logicalId);
            if (is_object($cmd)) {
                $cmd->remove();
            }
        }
        try {
            $oklyn->setChanged(true);
            $oklyn->save();
        } catch (Throwable $e) {
            log::add('oklyn', 'error', $oklyn->getHumanName() . ' : ' . $e->getMessage());
        }
    }
}

function oklyn_remove() {

}
