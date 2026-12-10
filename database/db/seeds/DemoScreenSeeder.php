<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Données de démonstration FICTIVES pour les nouveaux blocs de l'écran :
 * emploi du temps de la salle b204, offres, annonces et événements avec catégorie.
 * Noms d'enseignants et d'entreprises inventés : aucune vraie donnée personnelle.
 *
 * À lancer après DemoSeeder (salle b204, zones, compte admin). Ignoré si des cours existent déjà.
 */
class DemoScreenSeeder extends AbstractSeed
{
    public function getDependencies(): array
    {
        return ['DemoSeeder', 'ReferenceSeeder'];
    }

    public function run(): void
    {
        // 1. Vérifications
        if ((int) $this->fetchRow('SELECT COUNT(*) AS nb FROM course')['nb'] > 0) {
            $this->getOutput()->writeln('La base contient déjà des cours : DemoScreenSeeder ignoré.');
            return;
        }
        $room = $this->fetchRow("SELECT id FROM room WHERE code = 'b204'");
        $admin = $this->fetchRow("SELECT id FROM `user` WHERE email = 'admin@smartdisplay.local'");
        if ($room === false || $admin === false) {
            throw new RuntimeException('Lancer DemoSeeder avant DemoScreenSeeder (salle b204 et compte admin manquants).');
        }
        $roomId = (int) $room['id'];
        $adminId = (int) $admin['id'];
        $now = time();

        // 2. Emploi du temps de b204 (1 = lundi … 5 = vendredi)
        $slots = [
            [1, 'Réseaux et télécoms', 'Enseignant Réseaux', '08:00', '10:00'],
            [1, 'Anglais', 'Enseignante Anglais', '10:15', '11:15'],
            [1, 'Projet Smart Display', 'Enseignant Projet', '13:30', '15:30'],
            [2, 'Cybersécurité', 'Enseignante Cyber', '08:00', '10:00'],
            [2, 'Culture générale', 'Enseignante Lettres', '10:15', '12:15'],
            [2, 'Programmation', 'Enseignant Projet', '13:30', '15:30'],
            [3, 'Mathématiques', 'Enseignant Maths', '08:00', '09:00'],
            [3, 'Électronique', 'Enseignant Électronique', '09:15', '11:15'],
            [4, 'Réseaux et télécoms', 'Enseignant Réseaux', '08:00', '10:00'],
            [4, 'Projet Smart Display', 'Enseignant Projet', '10:15', '12:15'],
            [5, 'Programmation', 'Enseignant Projet', '08:00', '10:00'],
            [5, 'Projet Smart Display', 'Enseignant Projet', '13:30', '16:30'],
        ];
        $courses = [];
        foreach ($slots as [$day, $subject, $teacher, $start, $end]) {
            $courses[] = [
                'room_id' => $roomId, 'class_name' => 'BTS CIEL 2', 'subject' => $subject,
                'teacher' => $teacher, 'weekday' => $day, 'start_time' => $start, 'end_time' => $end,
            ];
        }
        $this->table('course')->insert($courses)->saveData();

        // 3. Offres (entreprises inventées), dont une expirée qui ne doit pas s'afficher
        $in60 = gmdate('Y-m-d', $now + 60 * 86400);
        $this->table('job_offer')->insert([
            ['type' => 'internship',     'job_title' => 'Technicien réseau',  'company' => 'Démo Réseaux Alpes', 'location' => 'Annecy',   'duration' => '8 semaines, à partir de janvier', 'contact' => 'Bureau des stages', 'expires_on' => $in60],
            ['type' => 'apprenticeship', 'job_title' => 'Administrateur systèmes junior', 'company' => 'Démo Numérique', 'location' => 'Chambéry', 'duration' => '2 jours en entreprise par semaine', 'contact' => 'Bureau des stages', 'expires_on' => $in60],
            ['type' => 'job',            'job_title' => 'Technicien support', 'company' => 'Démo Services',      'location' => 'Annecy',   'duration' => 'CDI, temps plein', 'contact' => 'Bureau des stages', 'expires_on' => gmdate('Y-m-d', $now - 86400)],
        ])->saveData();

        // 4. Annonces et événements avec catégorie, validés, sur les deux zones
        $zones = [];
        foreach ($this->fetchAll('SELECT id FROM zone') as $row) {
            $zones[] = (int) $row['id'];
        }
        // [type, catégorie, titre, texte, début d'affichage, fin d'affichage, date de l'événement]
        $items = [
            ['announcement', 'Important', 'Exercice d\'évacuation jeudi', 'L\'alarme sonnera vers 10 h. Suivez votre enseignant.', $now - 3600, $now + 7 * 86400, null],
            ['announcement', 'BDE', 'Tournoi de baby-foot', 'Inscriptions auprès du BDE jusqu\'à mercredi midi.', $now - 3600, $now + 7 * 86400, null],
            ['event', 'Projet', 'Démonstration Smart Display', 'Présentation publique du projet, hall.', $now - 3600, $now + 10 * 86400, $now + 9 * 86400],
            ['event', 'Vie scolaire', 'Forum des entreprises', '9 h à 16 h, gymnase.', $now - 3600, $now + 6 * 86400, $now + 5 * 86400],
        ];
        foreach ($items as [$type, $category, $title, $body, $start, $end, $eventAt]) {
            $this->table('content')->insert([
                'author_id' => $adminId, 'type' => $type, 'category' => $category, 'title' => $title, 'body' => $body,
                'start_at' => gmdate('Y-m-d H:i:s', $start), 'end_at' => gmdate('Y-m-d H:i:s', $end),
                'event_at' => $eventAt === null ? null : gmdate('Y-m-d H:i:s', $eventAt),
                'duration_s' => 10, 'priority' => $category === 'Important' ? 2 : 0, 'moderation_status' => 'valide',
            ])->saveData();
            $contentId = (int) $this->fetchRow('SELECT MAX(id) AS id FROM content')['id'];
            $links = [];
            foreach ($zones as $zoneId) {
                $links[] = ['content_id' => $contentId, 'zone_id' => $zoneId];
            }
            $this->table('content_zone')->insert($links)->saveData();
        }
    }
}
