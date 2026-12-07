<?php
/**
 * Pied de page : lecture des réglages
 *
 * @package Couturier
 */

declare(strict_types=1);

namespace Theme\Features\Footer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Logique partagée par l'écran d'admin (`FooterSettings`) et le contexte front
 * (`FooterContext`). Elle n'ajoute aucun hook et n'est donc pas une feature.
 *
 * **Une option autoloadée** : certifications (image de la médiathèque, lien
 * facultatif, dans l'ordre d'affichage), coordonnées du pré-footer « Nous trouver »
 * (adresse, téléphone, deux e-mails, horaires d'accueil), adresses des réseaux
 * sociaux, texte du copyright. La lire ne coûte rien ; seules les images restent à
 * résoudre.
 *
 * **Horaires** : un créneau par jour au plus (`{ open, close }` en `HH:MM`, fuseau du
 * site), `null` pour un jour fermé. L'affichage regroupe les jours consécutifs aux
 * horaires identiques (`hours_rows()`) ; le badge « Ouvert · ferme à … » est calculé
 * dans le navigateur à partir de `schedule()`, le cache de page figerait un calcul PHP.
 */
final class Footer {

    /** Option stockant les réglages du pied de page. */
    public const OPTION = 'couturier_footer';

    /** Slug de l'écran de réglages, préfixé par `ThemeContext::handle()`. */
    public const MENU_SLUG = 'footer';

    /**
     * Réseaux sociaux proposés : clé => nom. Ordre par défaut ; l'ordre affiché est
     * celui de l'écran. Chaque clé a son icône dans `resources/views/partials/footer/icons/`.
     */
    public const NETWORKS = [
        'facebook'  => 'Facebook',
        'instagram' => 'Instagram',
        'linkedin'  => 'LinkedIn',
        'youtube'   => 'YouTube',
    ];

    /** Jours de la semaine, du lundi au dimanche : clé => numéro ISO 8601. */
    public const DAYS = [
        'mon' => 1,
        'tue' => 2,
        'wed' => 3,
        'thu' => 4,
        'fri' => 5,
        'sat' => 6,
        'sun' => 7,
    ];

    /** Nombre d'e-mails du pré-footer (champs fixes). */
    public const EMAIL_COUNT = 2;

    /** Valeurs par défaut des champs. */
    private const DEFAULTS = [
        'certifications' => [],
        'contact'        => [],
        'social'         => [],
        'copyright'      => '',
    ];

    /**
     * Réglages enregistrés, complétés par les valeurs par défaut.
     *
     * @return array{certifications: list<array{image_id: int, url: string, enabled: bool}>, social: array<mixed>, copyright: string}
     */
    public static function settings(): array {
        $stored = get_option( self::OPTION, [] );

        return array_merge( self::DEFAULTS, is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : [] );
    }

    /**
     * Coordonnées du pré-footer, complétées par les valeurs par défaut : les deux
     * e-mails sont toujours présents, et les sept jours dans l'ordre de `DAYS`.
     *
     * @return array{street: string, city: string, access: string, phone: string, emails: list<array{label: string, email: string}>, hours: array<string, array{open: string, close: string}|null>}
     */
    public static function contact(): array {
        $stored = self::settings()['contact'];
        $stored = is_array( $stored ) ? $stored : [];
        $emails = is_array( $stored['emails'] ?? null ) ? array_values( $stored['emails'] ) : [];
        $hours  = is_array( $stored['hours'] ?? null ) ? $stored['hours'] : [];

        $contact = [
            'street' => (string) ( $stored['street'] ?? '' ),
            'city'   => (string) ( $stored['city'] ?? '' ),
            'access' => (string) ( $stored['access'] ?? '' ),
            'phone'  => (string) ( $stored['phone'] ?? '' ),
            'emails' => [],
            'hours'  => [],
        ];

        for ( $index = 0; $index < self::EMAIL_COUNT; $index++ ) {
            $contact['emails'][] = [
                'label' => (string) ( $emails[ $index ]['label'] ?? '' ),
                'email' => (string) ( $emails[ $index ]['email'] ?? '' ),
            ];
        }

        foreach ( array_keys( self::DAYS ) as $day ) {
            $slot = $hours[ $day ] ?? null;

            $contact['hours'][ $day ] = is_array( $slot ) && self::is_time( (string) ( $slot['open'] ?? '' ) ) && self::is_time( (string) ( $slot['close'] ?? '' ) )
                ? [ 'open' => (string) $slot['open'], 'close' => (string) $slot['close'] ]
                : null;
        }

        return $contact;
    }

    /**
     * Libellés par défaut des e-mails, dans l'ordre des champs, proposés en exemple
     * dans l'écran et affichés si le libellé est vide.
     *
     * @return list<string>
     */
    public static function default_email_labels(): array {
        return [
            __( 'Auto-école', 'couturier' ),
            __( 'Entreprises', 'couturier' ),
        ];
    }

    /**
     * E-mails renseignés, avec leur libellé (celui saisi, à défaut celui par défaut).
     *
     * @return list<array{label: string, email: string}>
     */
    public static function emails(): array {
        $defaults = self::default_email_labels();
        $emails   = [];

        foreach ( self::contact()['emails'] as $index => $item ) {
            if ( '' === $item['email'] ) {
                continue;
            }

            $emails[] = [
                'label' => '' !== $item['label'] ? $item['label'] : ( $defaults[ $index ] ?? '' ),
                'email' => $item['email'],
            ];
        }

        return $emails;
    }

    /**
     * Adresse d'itinéraire Google Maps vers l'adresse saisie (rue et ville), ou
     * chaîne vide sans adresse. Pas de clé d'API : lien public d'itinéraire.
     */
    public static function directions_url(): string {
        $contact = self::contact();
        $address = trim( implode( ', ', array_filter( [ $contact['street'], $contact['city'] ] ) ) );

        if ( '' === $address ) {
            return '';
        }

        return add_query_arg(
            [
                'api'         => '1',
                'destination' => rawurlencode( $address ),
            ],
            'https://www.google.com/maps/dir/'
        );
    }

    /**
     * Noms des jours : clé => [ nom, abréviation ], en minuscules.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function day_names(): array {
        return [
            'mon' => [ __( 'lundi', 'couturier' ), __( 'lun.', 'couturier' ) ],
            'tue' => [ __( 'mardi', 'couturier' ), __( 'mar.', 'couturier' ) ],
            'wed' => [ __( 'mercredi', 'couturier' ), __( 'mer.', 'couturier' ) ],
            'thu' => [ __( 'jeudi', 'couturier' ), __( 'jeu.', 'couturier' ) ],
            'fri' => [ __( 'vendredi', 'couturier' ), __( 'ven.', 'couturier' ) ],
            'sat' => [ __( 'samedi', 'couturier' ), __( 'sam.', 'couturier' ) ],
            'sun' => [ __( 'dimanche', 'couturier' ), __( 'dim.', 'couturier' ) ],
        ];
    }

    /**
     * Lignes d'horaires affichées : jours consécutifs aux horaires identiques
     * regroupés (« Lundi – vendredi » : « 8 h – 18 h » ; deux jours seulement :
     * « Lundi et mardi »), jours fermés compris (« Fermé »). Liste vide si aucun
     * jour n'est ouvert.
     *
     * `short` : libellé mobile, abrégé pour plusieurs jours seulement (« Lun. – ven. »,
     * « Lun. et mar. ») ;
     * un jour seul garde son nom entier (« Samedi »), comme sur la maquette.
     *
     * @return list<array{label: string, short: string, hours: string}>
     */
    public static function hours_rows(): array {
        $hours = self::contact()['hours'];

        if ( [] === array_filter( $hours ) ) {
            return [];
        }

        $names  = self::day_names();
        $groups = [];

        foreach ( $hours as $day => $slot ) {
            $last = array_key_last( $groups );

            if ( null !== $last && $groups[ $last ]['slot'] === $slot ) {
                $groups[ $last ]['to'] = $day;
                continue;
            }

            $groups[] = [ 'from' => $day, 'to' => $day, 'slot' => $slot ];
        }

        /* translators: %1$s : premier jour, %2$s : dernier jour d'au moins trois jours consécutifs (« lundi – vendredi »). */
        $range = _x( '%1$s – %2$s', 'plage de jours', 'couturier' );
        /* translators: %1$s, %2$s : deux jours consécutifs (« lundi et mardi »). */
        $pair = _x( '%1$s et %2$s', 'deux jours', 'couturier' );

        return array_map(
            static function ( array $group ) use ( $names, $range, $pair ): array {
                $single = $group['from'] === $group['to'];

                // Deux jours : « lundi et mardi » ; trois et plus : « lundi – vendredi ».
                if ( ! $single && 1 === self::DAYS[ $group['to'] ] - self::DAYS[ $group['from'] ] ) {
                    $range = $pair;
                }

                return [
                    'label' => self::ucfirst( $single ? $names[ $group['from'] ][0] : sprintf( $range, $names[ $group['from'] ][0], $names[ $group['to'] ][0] ) ),
                    'short' => self::ucfirst( $single ? $names[ $group['from'] ][0] : sprintf( $range, $names[ $group['from'] ][1], $names[ $group['to'] ][1] ) ),
                    'hours' => null === $group['slot']
                        ? __( 'Fermé', 'couturier' )
                        /* translators: %1$s : heure d'ouverture, %2$s : heure de fermeture (« 8 h – 18 h »). */
                        : sprintf( _x( '%1$s – %2$s', 'plage horaire', 'couturier' ), self::format_time( $group['slot']['open'] ), self::format_time( $group['slot']['close'] ) ),
                ];
            },
            $groups
        );
    }

    /**
     * Horaires pour le badge d'état calculé dans le navigateur, par numéro ISO du
     * jour : nom du jour, puis, s'il est ouvert, ouverture et fermeture en minutes
     * depuis minuit et déjà mises en forme (« 8 h ») — le JS n'a rien à traduire.
     *
     * @return array<int, array{day: string, open?: int, close?: int, open_label?: string, close_label?: string}>
     */
    public static function schedule(): array {
        $names    = self::day_names();
        $schedule = [];

        foreach ( self::contact()['hours'] as $day => $slot ) {
            $schedule[ self::DAYS[ $day ] ] = [ 'day' => $names[ $day ][0] ] + ( null === $slot ? [] : [
                'open'        => self::minutes( $slot['open'] ),
                'close'       => self::minutes( $slot['close'] ),
                'open_label'  => self::format_time( $slot['open'] ),
                'close_label' => self::format_time( $slot['close'] ),
            ] );
        }

        return $schedule;
    }

    /** Heure `HH:MM` à la française : « 8 h », « 17 h 30 » (espaces insécables). */
    public static function format_time( string $time ): string {
        [ $hours, $minutes ] = array_map( 'intval', explode( ':', $time ) + [ 1 => '0' ] );

        $formatted = 0 === $minutes
            /* translators: %d : heure pleine (« 8 h »). */
            ? sprintf( __( '%d h', 'couturier' ), $hours )
            /* translators: %1$d : heure, %2$02d : minutes (« 17 h 30 »). */
            : sprintf( __( '%1$d h %2$02d', 'couturier' ), $hours, $minutes );

        // Insécables : « 17 h 30 » ne se coupe jamais en fin de ligne.
        return str_replace( ' ', "\u{00A0}", $formatted );
    }

    /** Vrai pour une heure valide au format `HH:MM` (00:00 à 23:59). */
    public static function is_time( string $time ): bool {
        return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );
    }

    /** Minutes depuis minuit d'une heure `HH:MM`. */
    public static function minutes( string $time ): int {
        [ $hours, $minutes ] = array_map( 'intval', explode( ':', $time ) + [ 1 => '0' ] );

        return $hours * 60 + $minutes;
    }

    /** Première lettre en capitale (multioctet : « école » → « École »). */
    private static function ucfirst( string $text ): string {
        return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
    }

    /** Texte du copyright, après l'année : celui saisi, ou celui par défaut. */
    public static function copyright(): string {
        $copyright = self::settings()['copyright'];

        return '' !== $copyright ? $copyright : self::default_copyright();
    }

    /** Texte du copyright par défaut, proposé en exemple dans l'écran. */
    public static function default_copyright(): string {
        return __( 'Groupe Couturier · Sainte-Gemme-Moronval (28)', 'couturier' );
    }

    /**
     * Certifications dont l'image existe encore dans la médiathèque, actives ou non
     * (écran d'admin).
     *
     * Une image supprimée après l'enregistrement est ignorée, sans erreur. Une
     * certification enregistrée avant l'interrupteur « Activer » est active.
     *
     * @return list<array{image_id: int, url: string, enabled: bool}>
     */
    public static function certifications(): array {
        $certifications = self::settings()['certifications'];

        // Une seule requête pour toutes les images, au lieu d'une par logo.
        _prime_post_caches( array_column( $certifications, 'image_id' ) );

        return array_values(
            array_map(
                static fn( array $certification ): array => $certification + [ 'enabled' => true ],
                array_filter(
                    $certifications,
                    static fn( array $certification ): bool => self::is_valid_image( (int) $certification['image_id'] )
                )
            )
        );
    }

    /**
     * Certifications affichées sur le site : celles qui sont actives.
     *
     * @return list<array{image_id: int, url: string, enabled: bool}>
     */
    public static function active_certifications(): array {
        return array_values(
            array_filter(
                self::certifications(),
                static fn( array $certification ): bool => $certification['enabled']
            )
        );
    }

    /**
     * Tous les réseaux de `NETWORKS`, dans l'ordre enregistré (écran d'admin).
     *
     * Les réseaux absents de l'enregistrement (nouveau réseau, premier passage) sont
     * ajoutés à la fin, sans adresse. Un enregistrement antérieur à l'ordre et à
     * l'interrupteur (`{ réseau: adresse }`) est relu dans l'ordre de `NETWORKS`,
     * réseaux actifs.
     *
     * @return list<array{network: string, name: string, url: string, enabled: bool}>
     */
    public static function networks(): array {
        $stored = self::settings()['social'];

        if ( ! array_is_list( $stored ) ) {
            $stored = array_map(
                static fn( string $network, mixed $url ): array => [ 'network' => $network, 'url' => (string) $url ],
                array_keys( $stored ),
                $stored
            );
        }

        $networks = [];

        foreach ( $stored as $item ) {
            $network = (string) ( $item['network'] ?? '' );

            if ( isset( self::NETWORKS[ $network ] ) && ! isset( $networks[ $network ] ) ) {
                $networks[ $network ] = [
                    'network' => $network,
                    'name'    => self::NETWORKS[ $network ],
                    'url'     => (string) ( $item['url'] ?? '' ),
                    'enabled' => (bool) ( $item['enabled'] ?? true ),
                ];
            }
        }

        foreach ( self::NETWORKS as $network => $name ) {
            $networks[ $network ] ??= [
                'network' => $network,
                'name'    => $name,
                'url'     => '',
                'enabled' => true,
            ];
        }

        return array_values( $networks );
    }

    /**
     * Réseaux affichés sur le site : actifs et dont l'adresse est renseignée, dans
     * l'ordre enregistré.
     *
     * @return list<array{network: string, name: string, url: string, enabled: bool}>
     */
    public static function social(): array {
        return array_values(
            array_filter(
                self::networks(),
                static fn( array $item ): bool => $item['enabled'] && '' !== $item['url']
            )
        );
    }

    /**
     * Vrai si l'identifiant désigne une image de la médiathèque.
     *
     * Par son type MIME, et non `wp_attachment_is_image()`, qui ne connaît que les
     * extensions bitmap : un logo est souvent un SVG (feature `Admin\SvgSupport`).
     */
    public static function is_valid_image( int $image_id ): bool {
        return $image_id > 0
            && 'attachment' === get_post_type( $image_id )
            && str_starts_with( (string) get_post_mime_type( $image_id ), 'image/' );
    }

    /**
     * Texte alternatif d'une image, à défaut son titre.
     *
     * Le logo est le seul contenu de son lien : sans texte, le lien n'aurait pas
     * d'intitulé (WCAG 2.4.4, 4.1.2).
     */
    public static function image_alt( int $image_id ): string {
        $alt = trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );

        return '' !== $alt ? $alt : get_the_title( $image_id );
    }
}
