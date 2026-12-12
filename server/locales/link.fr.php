<?php

return [
    'disabled' => 'Le lien raccourci spécifié a été désactivé par son propriétaire ou par un administrateur.',
    'disabled_after_review' => 'Le lien raccourci spécifié a été désactivé par un administrateur après l\'examen d\'un signalement. Il ne peut pas être réactivé.',
    'expired' => 'Le lien raccourci spécifié a expiré.',
    'max_visits_reached' => 'Le lien raccourci spécifié a atteint son nombre maximal de visites.',
    'password.invalid' => 'Le mot de passe que vous avez fourni pour le lien raccourci est invalide. Veuillez le vérifier et réessayer.',
    'password.missing' => 'Le lien raccourci spécifié est protégé par un mot de passe. Veuillez fournir le fournir dans l\'en-tête HTTP « Authorization ».',
    'password.too_many_attempts' => 'Trop de mots de passe erronés ont été envoyés pour le lien raccourci spécifié. Veuillez réessayer plus tard.',
    'password.unexpected' => 'Le lien raccourci spécifié n\'est pas protégé par un mot de passe. Veuillez retirer l\'en-tête HTTP « Authorization ».',
    'reported' => 'Le lien raccourci spécifié a été signalé par un ou plusieurs utilisateurs. Ce lien doit être vérifié par un administrateur pour être de nouveau accessible.',
    'self_referencing_url' => 'L\'URL spécifiée mène au raccourcisseur d\'URL lui-même. Un lien raccourci ne peut pas pointer vers le raccourcisseur ni vers l\'un de ses liens.',
    'unknown_field' => 'Ce champ ne peut pas être modifié seul. Utilisez l\'un de ceux-ci : url, slug, password, '
        . 'expiresAt, maxVisits, reminderEmail.',
    'unreachable_url' => 'L\'URL spécifiée est inaccessible.'
];
