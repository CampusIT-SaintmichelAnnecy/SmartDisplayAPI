<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Données de référence (aussi en production) : grandeurs, seuils et réglages de l'écran.
 * Valeurs reprises du dossier du groupe interface (seuils_capteurs.json),
 * avec les codes du contrat MQTT : humidity (et non humidite), noise (et non son).
 *
 * Chaque partie n'est insérée que si sa table est vide : relançable sans doublon.
 */
class ReferenceSeeder extends AbstractSeed
{
    public function run(): void
    {
        // 1. Grandeurs : plage physique du capteur (fiche technique)
        if ($this->count('measure_type') === 0) {
            $this->table('measure_type')->insert([
                ['code' => 'pm25',        'label' => 'Particules fines PM2,5', 'unit' => 'µg/m³', 'model' => 'Nova SDS011', 'decimals' => 1, 'range_min' => 0,  'range_max' => 999.9],
                ['code' => 'pm10',        'label' => 'Particules PM10',        'unit' => 'µg/m³', 'model' => 'Nova SDS011', 'decimals' => 1, 'range_min' => 0,  'range_max' => 999.9],
                ['code' => 'temperature', 'label' => 'Température',            'unit' => '°C',    'model' => 'DHT11',       'decimals' => 1, 'range_min' => 0,  'range_max' => 50],
                ['code' => 'humidity',    'label' => 'Humidité',               'unit' => '%',     'model' => 'DHT11',       'decimals' => 0, 'range_min' => 20, 'range_max' => 90],
                ['code' => 'noise',       'label' => 'Niveau sonore',          'unit' => 'dBA',   'model' => 'DFRobot Gravity Sound Level Meter V1.0', 'decimals' => 0, 'range_min' => 30, 'range_max' => 130],
                ['code' => 'presence',    'label' => 'Présence',               'unit' => 'bool',  'model' => 'Keyestudio PIR', 'decimals' => 0, 'range_min' => 0, 'range_max' => 1],
            ])->saveData();
        }

        // 2. Seuils : [grandeur, ordre, libellé, min inclus, max exclu, couleur, alerte]
        if ($this->count('threshold') === 0) {
            $types = $this->idsByCode('measure_type');
            $levels = [
                ['pm25', 1, 'Bon', 0, 10, '#4FD6C4', 0],
                ['pm25', 2, 'Moyen', 10, 20, '#8BD38E', 0],
                ['pm25', 3, 'Dégradé', 20, 25, '#F0CF4A', 0],
                ['pm25', 4, 'Mauvais', 25, 50, '#F48B4C', 1],
                ['pm25', 5, 'Très mauvais', 50, 75, '#E5484D', 1],
                ['pm25', 6, 'Extrêmement mauvais', 75, null, '#B866E0', 1],
                ['pm10', 1, 'Bon', 0, 20, '#4FD6C4', 0],
                ['pm10', 2, 'Moyen', 20, 40, '#8BD38E', 0],
                ['pm10', 3, 'Dégradé', 40, 50, '#F0CF4A', 0],
                ['pm10', 4, 'Mauvais', 50, 100, '#F48B4C', 1],
                ['pm10', 5, 'Très mauvais', 100, 150, '#E5484D', 1],
                ['pm10', 6, 'Extrêmement mauvais', 150, null, '#B866E0', 1],
                ['temperature', 1, 'Frais', null, 18, '#7DA6F2', 0],
                ['temperature', 2, 'Confortable', 18, 25, '#4FD6C4', 0],
                ['temperature', 3, 'Chaud', 25, 28, '#F0CF4A', 0],
                ['temperature', 4, 'Très chaud', 28, null, '#E5484D', 1],
                ['humidity', 1, 'Air trop sec', null, 30, '#F0CF4A', 1],
                ['humidity', 2, 'Un peu sec', 30, 40, '#8BD38E', 0],
                ['humidity', 3, 'Idéale', 40, 60, '#4FD6C4', 0],
                ['humidity', 4, 'Un peu humide', 60, 70, '#8BD38E', 0],
                ['humidity', 5, 'Air trop humide', 70, null, '#F0CF4A', 1],
                ['noise', 1, 'Calme', null, 45, '#4FD6C4', 0],
                ['noise', 2, 'Conversation', 45, 60, '#8BD38E', 0],
                ['noise', 3, 'Bruyant', 60, 70, '#F0CF4A', 0],
                ['noise', 4, 'Très bruyant', 70, 85, '#F48B4C', 1],
                ['noise', 5, 'Nocif pour l\'audition', 85, null, '#E5484D', 1],
                ['presence', 1, 'Libre', null, 1, '#5B7782', 0],
                ['presence', 2, 'Occupée', 1, null, '#8ACFE4', 0],
            ];
            $rows = [];
            foreach ($levels as [$type, $order, $label, $min, $max, $color, $alert]) {
                $rows[] = [
                    'measure_type_id' => $types[$type], 'sort_order' => $order, 'label' => $label,
                    'min_value' => $min, 'max_value' => $max, 'color' => $color, 'is_alert' => $alert,
                ];
            }
            $this->table('threshold')->insert($rows)->saveData();
        }

        // 3. Réglages de l'écran
        if ($this->count('setting') === 0) {
            $this->table('setting')->insert([
                ['name' => 'site_name',         'value' => 'Campus Saint-Michel, Annecy', 'description' => 'Texte sous le nom de la salle'],
                ['name' => 'weather_city',      'value' => 'Annecy',  'description' => 'Ville affichée dans le bloc météo'],
                ['name' => 'weather_latitude',  'value' => '45.8992', 'description' => 'Latitude pour l\'API météo'],
                ['name' => 'weather_longitude', 'value' => '6.1294',  'description' => 'Longitude pour l\'API météo'],
                ['name' => 'offer_duration_s',  'value' => '11',      'description' => 'Durée d\'affichage de chaque offre (secondes)'],
                ['name' => 'sensor_silence_s',  'value' => '120',     'description' => 'Au-delà, un capteur sans message est signalé silencieux'],
                ['name' => 'offers_contact',    'value' => 'Candidature : bureau des stages', 'description' => 'Ligne en bas du bloc des offres'],
            ])->saveData();
        }
    }

    private function count(string $table): int
    {
        return (int) $this->fetchRow("SELECT COUNT(*) AS nb FROM $table")['nb'];
    }

    /**
     * Renvoie [code => id] pour une table qui a une colonne code, par exemple ['pm25' => 1].
     */
    private function idsByCode(string $table): array
    {
        $ids = [];
        foreach ($this->fetchAll("SELECT id, code FROM $table") as $row) {
            $ids[$row['code']] = (int) $row['id'];
        }
        return $ids;
    }
}
