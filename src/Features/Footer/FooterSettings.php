<?php
/**
 * Écran d'admin du pied de page
 *
 * @package Couturier
 */

declare(strict_types=1);

namespace Theme\Features\Footer;

use Deefuse\ThemeCore\Contracts\FeatureInterface;
use Deefuse\ThemeCore\ThemeContext;
use Theme\Features\Admin\HelpScreen;
use Theme\Support\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Ajoute au menu « Apparence » un écran « Pied de page » : certifications (logo de la
 * médiathèque, lien facultatif), coordonnées « Nous trouver » (adresse, téléphone,
 * e-mails, horaires d'accueil), réseaux sociaux (adresse), certifications et réseaux
 * dans l'ordre d'affichage et avec un interrupteur « Activer », et texte du copyright.
 *
 * **Un onglet par section** (`&tab={slug}`, liens natifs `nav-tab-wrapper` comme la
 * page d'aide, sans JS). Chaque onglet ne poste que sa section, nommée par le champ
 * caché `_section` : le nettoyage repart des réglages enregistrés et ne remplace que
 * celle-là — sinon enregistrer un onglet viderait les autres. Le retour d'`options.php`
 * se fait sur l'onglet d'origine (`_wp_http_referer`, posé par `settings_fields()`).
 *
 * **Settings API, ouverte aux éditeurs**, comme l'écran « Offre du moment » : le
 * filtre `option_page_capability_{groupe}` abaisse l'exigence de `options.php` à
 * `CAPABILITY` pour ce seul groupe de réglages.
 *
 * **Deux tableaux réordonnables, une ligne par élément**, pour tenir peu de place
 * (classes `couturier-sortable__*`, communes aux deux). Une poignée « ≡ » par ligne :
 * glisser-déposer (jQuery UI Sortable, comme Nested Pages), flèches ↑ ↓ au clavier,
 * ou clic pour un menu de déplacement ; « Supprimer » en plus pour les certifications.
 * Chaque déplacement est annoncé par une région `role="status"`.
 * Les réseaux sont une liste fixe (`Footer::NETWORKS`, une icône chacun) : ni ajout
 * ni retrait, un réseau inutile se désactive ou reste sans adresse.
 *
 * **Lignes sans index.** Les champs sont postés en tableaux parallèles
 * (`image_id[]`, `url[]`, `enabled[]` ; `network[]`, `url[]`, `enabled[]`) : leur ordre
 * est celui du DOM, que le script de l'écran (`resources/js/editor/footer-settings.js`)
 * réordonne sans avoir à renuméroter les noms. L'interrupteur « Activer » est une case
 * sans nom, recopiée par le script dans un champ caché `enabled[]` (1 ou 0) : une case
 * décochée n'est pas postée, et décalerait les tableaux.
 */
final class FooterSettings implements FeatureInterface {

    /** Capability requise (éditeurs et administrateurs). */
    public const CAPABILITY = 'edit_others_pages';

    /** Groupe de réglages, transmis par le formulaire à `options.php`. */
    private const GROUP = 'couturier_footer';

    /** Script de l'écran, relatif à la racine du thème. */
    private const SCRIPT = 'resources/js/editor/footer-settings.js';

    /** Sections de l'option, dans l'ordre des onglets. */
    private const SECTIONS = [ 'certifications', 'contact', 'social', 'copyright' ];

    /** Jeton remplacé par une clé unique dans le gabarit d'une nouvelle ligne. */
    private const ROW_KEY = '__KEY__';

    /** Suffixe de hook de l'écran, pour n'y charger le script qu'à lui. */
    private string $hook_suffix = '';

    /**
     * Réglages déjà nettoyés pendant la requête : à la première sauvegarde,
     * WordPress appelle le nettoyage deux fois (`update_option()` puis
     * `add_option()`), et chaque erreur s'afficherait en double.
     */
    private ?array $sanitized = null;

    /**
     * @param ThemeContext $context Identité du thème, pour le slug et les handles.
     */
    public function __construct(
        private readonly ThemeContext $context,
    ) {}

    /** Enregistre l'écran, le réglage, le script et la purge du cache de page. */
    public function register(): void {
        add_action( 'admin_menu', [ $this, 'add_page' ] );
        add_action( 'admin_init', [ $this, 'register_setting' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );

        // Le pied de page est sur toutes les pages : son enregistrement vide le cache de page.
        add_action( 'add_option_' . Footer::OPTION, [ PageCache::class, 'purge' ], 10, 0 );
        add_action( 'update_option_' . Footer::OPTION, [ PageCache::class, 'purge' ], 10, 0 );
        add_filter( 'option_page_capability_' . self::GROUP, static fn(): string => self::CAPABILITY );

        add_filter( HelpScreen::TABS_FILTER, [ $this, 'help_tab' ] );
    }

    /** Courte description affichée sur la page « Fonctionnalités du thème ». */
    public function description(): string {
        return __( 'Écran « Pied de page », en onglets : logos des certifications et leurs liens, coordonnées et horaires d\'accueil, réseaux sociaux, texte du copyright.', 'couturier' );
    }

    /**
     * Ajoute l'écran au menu « Apparence ».
     *
     * Un éditeur n'a pas `edit_theme_options`, requis par « Apparence » : WordPress
     * affiche alors le menu pour lui avec ce seul sous-menu, et le fait pointer
     * dessus (cf. `wp-admin/includes/menu.php`).
     */
    public function add_page(): void {
        $this->hook_suffix = (string) add_theme_page(
            __( 'Pied de page', 'couturier' ),
            __( 'Pied de page', 'couturier' ),
            self::CAPABILITY,
            $this->context->handle( Footer::MENU_SLUG ),
            [ $this, 'render' ]
        );
    }

    /**
     * Déclare l'onglet « Pied de page » de la page d'aide
     * (gabarit `resources/views/admin/help/footer.twig`).
     *
     * Le lien vers Apparence › Menus n'est donné qu'à qui peut modifier les menus
     * (`edit_theme_options`) : un éditeur ne le peut pas.
     *
     * @param array<string, array<string, mixed>> $tabs Onglets déjà déclarés.
     * @return array<string, array<string, mixed>>
     */
    public function help_tab( array $tabs ): array {
        $tabs['footer'] = [
            'label'    => __( 'Pied de page', 'couturier' ),
            'priority' => 20,
            'context'  => [
                'footer_url' => admin_url( 'themes.php?page=' . $this->context->handle( Footer::MENU_SLUG ) ),
                'media_url'  => admin_url( 'upload.php' ),
                'menus_url'  => current_user_can( 'edit_theme_options' ) ? admin_url( 'nav-menus.php' ) : '',
                'networks'   => array_values( Footer::NETWORKS ),
            ],
        ];

        return $tabs;
    }

    /** Déclare l'option, autoloadée, et son nettoyage. */
    public function register_setting(): void {
        register_setting(
            self::GROUP,
            Footer::OPTION,
            [
                'type'              => 'object',
                'sanitize_callback' => [ $this, 'sanitize' ],
                'show_in_rest'      => false,
                'autoload'          => true,
            ]
        );
    }

    /**
     * Charge la modale de la médiathèque et le script de l'écran, sur cet écran seulement.
     *
     * Le script est injecté en ligne, sur un handle sans source, comme ceux de
     * l'éditeur : rien à builder, rien à servir depuis `dist/`.
     */
    public function enqueue( string $hook_suffix ): void {
        if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
            return;
        }

        $path = get_theme_file_path( self::SCRIPT );

        if ( ! is_readable( $path ) ) {
            return;
        }

        wp_enqueue_media();

        $handle = $this->context->handle( 'footer-settings' );
        $l10n   = [
            'rowKey'       => self::ROW_KEY,
            'mediaTitle'   => __( 'Logo de la certification', 'couturier' ),
            'mediaButton'  => __( 'Utiliser cette image', 'couturier' ),
            'changeImage'  => __( 'Changer', 'couturier' ),
            'yes'          => __( 'Oui', 'couturier' ),
            'no'           => __( 'Non', 'couturier' ),
            'added'        => __( 'Certification ajoutée. Choisissez son image.', 'couturier' ),
            'imageChosen'  => __( 'Image choisie.', 'couturier' ),
        ];

        wp_register_script( $handle, false, [ 'media-editor', 'jquery-ui-sortable' ], null, true );
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, 'window.couturierFooterSettings = ' . wp_json_encode( $l10n ) . ';', 'before' );
        wp_add_inline_script( $handle, (string) file_get_contents( $path ) );

        // Mise en forme des tableaux, propre à cet écran. Interrupteur « Activer » :
        // la case à cocher native, redessinée en glissière (même clavier, même
        // lecteur d'écran). Contrastes sur blanc (WCAG 1.4.11) : contour et pastille
        // grise `#8c8f94` 3,3:1, piste pétrole `#004e63` 9,25:1.
        wp_add_inline_style( 'common', '
            .couturier-sortable { max-width: 60rem; }
            .widefat.couturier-sortable tbody th, .widefat.couturier-sortable tbody td { vertical-align: middle; }
            .couturier-sortable .column-logo { width: 14rem; }
            .couturier-sortable .column-network { width: 10rem; }
            .couturier-sortable .column-enabled { width: 6rem; }
            .couturier-sortable .column-number { position: relative; width: 4rem; white-space: nowrap; }
            .couturier-sortable .column-actions { width: 5.5rem; text-align: right; }
            .couturier-sortable__number { display: inline-block; min-width: 1.25rem; }
            .couturier-sortable__placeholder td { height: 3rem; background: #f0f4f6; outline: 2px dashed #8c8f94; outline-offset: -2px; }
            .couturier-sortable__row.ui-sortable-helper { display: table; background: #fff; box-shadow: 0 6px 20px rgba(0, 0, 0, .15); }
            .couturier-sortable__handle { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; margin-left: .25rem; padding: 0; color: #8c8f94; vertical-align: middle; background: none; border: 0; border-radius: 3px; cursor: grab; }
            .couturier-sortable__handle:hover, .couturier-sortable__handle[aria-expanded="true"] { color: #1d2327; }
            .couturier-sortable__handle:focus-visible { color: #1d2327; outline: 2px solid #004e63; outline-offset: 1px; }
            .couturier-sortable__handle:active { cursor: grabbing; }
            .couturier-sortable__menu { position: absolute; z-index: 10; top: calc(100% - .25rem); left: .5rem; min-width: 11rem; padding: .25rem 0; text-align: left; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; box-shadow: 0 4px 12px rgba(0, 0, 0, .15); }
            .couturier-sortable__menu[hidden] { display: none; }
            .couturier-sortable__menu button { display: block; width: 100%; padding: .4rem .75rem; text-align: left; background: none; border: 0; cursor: pointer; }
            .couturier-sortable__menu button:hover:not(:disabled), .couturier-sortable__menu button:focus { background: #f0f4f6; outline: none; }
            .couturier-sortable__menu button:disabled { color: #a7aaad; cursor: default; }
            .couturier-sortable .column-enabled label { display: inline-flex; align-items: center; gap: .5rem; min-height: 1.5rem; cursor: pointer; }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle { appearance: none; position: relative; flex: none; width: 2.5rem; height: 1.375rem; margin: 0; border: 1px solid #8c8f94; border-radius: 999px; background: #fff; box-shadow: none; cursor: pointer; transition: background-color .15s, border-color .15s; }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle::before { content: none; }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle::after { content: ""; position: absolute; top: 2px; left: 2px; width: 1rem; height: 1rem; border-radius: 50%; background: #8c8f94; transition: transform .15s, background-color .15s; }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle:checked { background: #004e63; border-color: #004e63; }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle:checked::after { background: #fff; transform: translateX(1.125rem); }
            .couturier-sortable input[type="checkbox"].couturier-sortable__toggle:focus-visible { outline: 2px solid #004e63; outline-offset: 2px; }
            @media (prefers-reduced-motion: reduce) { .couturier-sortable input[type="checkbox"].couturier-sortable__toggle, .couturier-sortable input[type="checkbox"].couturier-sortable__toggle::after { transition: none; } }
            .couturier-certification__logo { display: flex; align-items: center; gap: .75rem; }
            .couturier-certification__preview { display: flex; align-items: center; justify-content: center; width: 6rem; height: 2.5rem; }
            .couturier-certification__preview img { max-width: 100%; max-height: 100%; width: auto; height: auto; }
            .couturier-certification__alt-warning { margin: .25rem 0 0; }
            .couturier-network { display: inline-flex; align-items: center; gap: .5rem; }
            .couturier-network svg { width: 1.25rem; height: 1.25rem; color: #1d2327; }
            .couturier-footer-tab { margin-top: 1.5rem; }
            .couturier-hours { max-width: 36rem; }
            .couturier-email-fields { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 0 1.5rem; }
            .couturier-email-fields p { margin: 0; }
            .form-table .widefat.couturier-hours th, .form-table .widefat.couturier-hours td { width: auto; padding: 8px 10px; vertical-align: middle; }
            .couturier-hours input[type="time"] { width: 8rem; }
        ' );
    }

    /**
     * Nettoie la saisie de l'onglet posté (`_section`) et la fusionne avec les
     * réglages enregistrés. Sans `_section` reconnue, toutes les sections sont lues.
     *
     * Une saisie invalide (adresse web, e-mail, horaire) est retirée, signalée par
     * une erreur qui nomme la ligne en cause (WCAG 3.3.1).
     *
     * @param mixed $input Valeurs postées.
     * @return array{certifications: list<array{image_id: int, url: string, enabled: bool}>, contact: array<string, mixed>, social: array<mixed>, copyright: string}
     */
    public function sanitize( mixed $input ): array {
        if ( null !== $this->sanitized ) {
            return $this->sanitized;
        }

        $input    = is_array( $input ) ? $input : [];
        $section  = sanitize_key( (string) ( $input['_section'] ?? '' ) );
        $sections = in_array( $section, self::SECTIONS, true ) ? [ $section ] : self::SECTIONS;
        $settings = Footer::settings();

        foreach ( $sections as $name ) {
            $settings[ $name ] = match ( $name ) {
                'certifications' => $this->sanitize_certifications( $input ),
                'contact'        => $this->sanitize_contact( $input ),
                'social'         => $this->sanitize_social( $input ),
                'copyright'      => sanitize_text_field( (string) ( $input['copyright'] ?? '' ) ),
            };
        }

        return $this->sanitized = $settings;
    }

    /**
     * Certifications : tableaux parallèles, dans l'ordre du formulaire ; image
     * obligatoire, lien http(s) facultatif.
     *
     * @param array<string, mixed> $input Valeurs postées.
     * @return list<array{image_id: int, url: string, enabled: bool}>
     */
    private function sanitize_certifications( array $input ): array {
        $posted    = is_array( $input['certifications'] ?? null ) ? $input['certifications'] : [];
        $image_ids = array_values( (array) ( $posted['image_id'] ?? [] ) );
        $urls      = array_values( (array) ( $posted['url'] ?? [] ) );
        $enabled   = array_values( (array) ( $posted['enabled'] ?? [] ) );

        $certifications = [];

        foreach ( $image_ids as $index => $image_id ) {
            $image_id = absint( $image_id );
            $raw_url  = trim( (string) ( $urls[ $index ] ?? '' ) );

            if ( ! Footer::is_valid_image( $image_id ) ) {
                if ( '' !== $raw_url ) {
                    add_settings_error(
                        Footer::OPTION,
                        'certification-' . $index,
                        /* translators: %d : numéro de la certification dans la liste. */
                        sprintf( __( 'Certification %d : aucune image choisie, elle a été ignorée.', 'couturier' ), $index + 1 ),
                        'warning'
                    );
                }

                continue;
            }

            $url = $this->sanitize_url( $raw_url );

            if ( '' !== $raw_url && '' === $url ) {
                add_settings_error(
                    Footer::OPTION,
                    'certification-' . $index,
                    /* translators: %d : numéro de la certification dans la liste. */
                    sprintf( __( 'Certification %d : le lien n\'est pas une adresse web valide (https://…), il a été retiré.', 'couturier' ), $index + 1 )
                );
            }

            $certifications[] = [
                'image_id' => $image_id,
                'url'      => $url,
                'enabled'  => '0' !== (string) ( $enabled[ $index ] ?? '1' ),
            ];
        }

        return $certifications;
    }

    /**
     * Coordonnées « Nous trouver » : textes, e-mails valides, horaires d'un créneau
     * par jour (fermeture après l'ouverture ; sinon jour enregistré fermé et signalé).
     *
     * @param array<string, mixed> $input Valeurs postées.
     * @return array{street: string, city: string, access: string, phone: string, emails: list<array{label: string, email: string}>, hours: array<string, array{open: string, close: string}|null>}
     */
    private function sanitize_contact( array $input ): array {
        $posted = is_array( $input['contact'] ?? null ) ? $input['contact'] : [];
        $emails = is_array( $posted['emails'] ?? null ) ? array_values( $posted['emails'] ) : [];
        $hours  = is_array( $posted['hours'] ?? null ) ? $posted['hours'] : [];
        $names  = Footer::day_names();

        $contact = [
            'street' => sanitize_text_field( (string) ( $posted['street'] ?? '' ) ),
            'city'   => sanitize_text_field( (string) ( $posted['city'] ?? '' ) ),
            'access' => sanitize_textarea_field( (string) ( $posted['access'] ?? '' ) ),
            'phone'  => sanitize_text_field( (string) ( $posted['phone'] ?? '' ) ),
            'emails' => [],
            'hours'  => [],
        ];

        for ( $index = 0; $index < Footer::EMAIL_COUNT; $index++ ) {
            $item  = is_array( $emails[ $index ] ?? null ) ? $emails[ $index ] : [];
            $raw   = trim( (string) ( $item['email'] ?? '' ) );
            $email = sanitize_email( $raw );

            if ( '' !== $raw && ! is_email( $email ) ) {
                add_settings_error(
                    Footer::OPTION,
                    'email-' . $index,
                    /* translators: %d : numéro de l'e-mail (1 ou 2). */
                    sprintf( __( 'E-mail %d : l\'adresse n\'est pas valide, elle a été retirée.', 'couturier' ), $index + 1 )
                );
                $email = '';
            }

            $contact['emails'][] = [
                'label' => sanitize_text_field( (string) ( $item['label'] ?? '' ) ),
                'email' => $email,
            ];
        }

        foreach ( array_keys( Footer::DAYS ) as $day ) {
            $slot  = is_array( $hours[ $day ] ?? null ) ? $hours[ $day ] : [];
            $open  = trim( (string) ( $slot['open'] ?? '' ) );
            $close = trim( (string) ( $slot['close'] ?? '' ) );

            $contact['hours'][ $day ] = null;

            if ( ! empty( $slot['closed'] ) || ( '' === $open && '' === $close ) ) {
                continue;
            }

            if ( ! Footer::is_time( $open ) || ! Footer::is_time( $close ) || Footer::minutes( $close ) <= Footer::minutes( $open ) ) {
                add_settings_error(
                    Footer::OPTION,
                    'hours-' . $day,
                    /* translators: %s : jour de la semaine (« lundi »). */
                    sprintf( __( 'Horaires du %s : il faut une heure d\'ouverture et une heure de fermeture plus tardive. Le jour a été enregistré fermé.', 'couturier' ), $names[ $day ][0] )
                );
                continue;
            }

            $contact['hours'][ $day ] = [ 'open' => $open, 'close' => $close ];
        }

        return $contact;
    }

    /**
     * Réseaux sociaux : tableaux parallèles, dans l'ordre du formulaire ; réseaux de
     * `Footer::NETWORKS` seulement, une fois chacun, adresse http(s).
     *
     * @param array<string, mixed> $input Valeurs postées.
     * @return list<array{network: string, url: string, enabled: bool}>
     */
    private function sanitize_social( array $input ): array {
        $posted_social = is_array( $input['social'] ?? null ) ? $input['social'] : [];
        $networks      = array_values( (array) ( $posted_social['network'] ?? [] ) );
        $social_urls   = array_values( (array) ( $posted_social['url'] ?? [] ) );
        $social_on     = array_values( (array) ( $posted_social['enabled'] ?? [] ) );
        $social        = [];

        foreach ( $networks as $index => $network ) {
            $network = sanitize_key( (string) $network );

            if ( ! isset( Footer::NETWORKS[ $network ] ) || in_array( $network, array_column( $social, 'network' ), true ) ) {
                continue;
            }

            $raw_url = trim( (string) ( $social_urls[ $index ] ?? '' ) );
            $url     = $this->sanitize_url( $raw_url );

            if ( '' !== $raw_url && '' === $url ) {
                add_settings_error(
                    Footer::OPTION,
                    'social-' . $network,
                    /* translators: %s : nom du réseau social. */
                    sprintf( __( '%s : l\'adresse n\'est pas une adresse web valide (https://…), elle a été retirée.', 'couturier' ), Footer::NETWORKS[ $network ] )
                );
            }

            $social[] = [
                'network' => $network,
                'url'     => $url,
                'enabled' => '0' !== (string) ( $social_on[ $index ] ?? '1' ),
            ];
        }

        return $social;
    }

    /**
     * Intitulés des onglets, dans l'ordre de `SECTIONS`.
     *
     * @return array<string, string>
     */
    private function tabs(): array {
        return [
            'certifications' => __( 'Logos de réassurance et certifications', 'couturier' ),
            'contact'        => __( 'Nous trouver', 'couturier' ),
            'social'         => __( 'Réseaux sociaux', 'couturier' ),
            'copyright'      => __( 'Copyright', 'couturier' ),
        ];
    }

    /** Affiche l'écran : barre d'onglets, puis le formulaire de l'onglet courant. */
    public function render(): void {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            return;
        }

        $tabs    = $this->tabs();
        $current = sanitize_key( (string) ( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple navigation.
        $current = isset( $tabs[ $current ] ) ? $current : (string) array_key_first( $tabs );
        $url     = admin_url( 'themes.php?page=' . $this->context->handle( Footer::MENU_SLUG ) );

        echo '<div class="wrap">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';

        // Notice verte après l'enregistrement. WordPress ne l'ajoute que sur les écrans
        // du menu Réglages (`options-head.php`) : celui-ci est sous Apparence. Les
        // avertissements éventuels (adresse retirée…) s'affichent en plus : la saisie
        // a bien été enregistrée, corrigée.
        if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage, posé par options.php.
            add_settings_error( Footer::OPTION, 'settings_updated', __( 'Réglages enregistrés.', 'couturier' ), 'success' );
        }

        settings_errors( Footer::OPTION );

        printf( '<nav class="nav-tab-wrapper" aria-label="%s">', esc_attr__( 'Sections du pied de page', 'couturier' ) );
        foreach ( $tabs as $slug => $label ) {
            printf(
                '<a class="nav-tab%1$s" href="%2$s"%3$s>%4$s</a>',
                $slug === $current ? ' nav-tab-active' : '',
                esc_url( add_query_arg( 'tab', $slug, $url ) ),
                $slug === $current ? ' aria-current="page"' : '',
                esc_html( $label )
            );
        }
        echo '</nav>';

        echo '<form method="post" action="options.php" novalidate="novalidate" class="couturier-footer-tab">';
        settings_fields( self::GROUP );
        printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( Footer::OPTION . '[_section]' ), esc_attr( $current ) );

        match ( $current ) {
            'certifications' => $this->render_certifications_tab(),
            'contact'        => $this->render_contact_tab(),
            'social'         => $this->render_social_tab(),
            'copyright'      => $this->render_copyright_tab(),
        };

        submit_button();
        echo '</form></div>';
    }

    /** Onglet des certifications : tableau réordonnable, gabarit de ligne, ajout. */
    private function render_certifications_tab(): void {
        echo '<h2>' . esc_html__( 'Logos de réassurance et certifications', 'couturier' ) . '</h2>';
        echo '<p id="couturier-certifications-description">' . esc_html__( 'Logos affichés en tête du pied de page, dans cet ordre. Le texte alternatif de chaque image, saisi dans la médiathèque, sert d\'intitulé au logo : par exemple « Qualiopi, processus certifié ».', 'couturier' ) . '</p>';

        $this->open_table(
            'couturier-certifications',
            'couturier-certifications-description',
            [ 'column-logo' => __( 'Logo', 'couturier' ), '' => __( 'Lien (facultatif)', 'couturier' ) ],
            /* translators: %d : nouvelle position de la certification. */
            __( 'Certification déplacée en position %d.', 'couturier' ),
            __( 'Certification supprimée.', 'couturier' )
        );

        foreach ( Footer::certifications() as $index => $certification ) {
            $this->render_certification( (string) $index, $index + 1, $certification['image_id'], $certification['url'], $certification['enabled'] );
        }

        echo '</tbody></table>';

        // Gabarit d'une ligne vierge, cloné par le script.
        echo '<template id="couturier-certification-template">';
        $this->render_certification( self::ROW_KEY, 0, 0, '', true );
        echo '</template>';

        printf(
            '<p><button type="button" class="button" id="couturier-certification-add">%s</button></p>',
            esc_html__( 'Ajouter une certification', 'couturier' )
        );

        // Annonces des déplacements, retraits et ajouts.
        echo '<p class="screen-reader-text" role="status" id="couturier-footer-status"></p>';
    }

    /** Onglet « Nous trouver » : adresse, téléphone, e-mails, horaires d'accueil. */
    private function render_contact_tab(): void {
        $contact = Footer::contact();
        $errors  = array_column( get_settings_errors( Footer::OPTION ), 'code' );
        $field   = static fn( string $path ): string => Footer::OPTION . '[contact]' . $path;

        echo '<h2>' . esc_html__( 'Nous trouver', 'couturier' ) . '</h2>';
        echo '<p>' . esc_html__( 'Coordonnées affichées sous les logos, en trois colonnes : adresse, téléphone, horaires d\'accueil. Une colonne sans contenu n\'est pas affichée.', 'couturier' ) . '</p>';

        echo '<table class="form-table" role="presentation"><tbody>';

        // Adresse.
        printf(
            '<tr><th scope="row"><label for="couturier-contact-street">%1$s</label></th><td><input type="text" class="regular-text" id="couturier-contact-street" name="%2$s" value="%3$s" autocomplete="off"></td></tr>',
            esc_html__( 'Adresse', 'couturier' ),
            esc_attr( $field( '[street]' ) ),
            esc_attr( $contact['street'] )
        );
        printf(
            '<tr><th scope="row"><label for="couturier-contact-city">%1$s</label></th><td><input type="text" class="regular-text" id="couturier-contact-city" name="%2$s" value="%3$s" aria-describedby="couturier-contact-city-description" autocomplete="off"><p class="description" id="couturier-contact-city-description">%4$s</p></td></tr>',
            esc_html__( 'Code postal et ville', 'couturier' ),
            esc_attr( $field( '[city]' ) ),
            esc_attr( $contact['city'] ),
            esc_html__( 'Le bouton « Itinéraire » ouvre Google Maps sur l\'adresse et la ville saisies.', 'couturier' )
        );
        printf(
            '<tr><th scope="row"><label for="couturier-contact-access">%1$s</label></th><td><textarea class="large-text" rows="2" id="couturier-contact-access" name="%2$s" aria-describedby="couturier-contact-access-description">%3$s</textarea><p class="description" id="couturier-contact-access-description">%4$s</p></td></tr>',
            esc_html__( 'Accès', 'couturier' ),
            esc_attr( $field( '[access]' ) ),
            esc_textarea( $contact['access'] ),
            esc_html__( 'Facultatif. Par exemple : « À 15 min de Dreux · Parking gratuit ».', 'couturier' )
        );

        // Téléphone.
        printf(
            '<tr><th scope="row"><label for="couturier-contact-phone">%1$s</label></th><td><input type="tel" class="regular-text" id="couturier-contact-phone" name="%2$s" value="%3$s" placeholder="02 37 00 00 00" autocomplete="off"></td></tr>',
            esc_html__( 'Téléphone', 'couturier' ),
            esc_attr( $field( '[phone]' ) ),
            esc_attr( $contact['phone'] )
        );

        // E-mails : deux champs fixes, libellé et adresse.
        $defaults = Footer::default_email_labels();

        foreach ( $contact['emails'] as $index => $item ) {
            $invalid = in_array( 'email-' . $index, $errors, true );

            printf(
                '<tr><th scope="row">%1$s</th><td><fieldset class="couturier-email-fields"><legend class="screen-reader-text">%1$s</legend><p><label for="couturier-contact-email-label-%2$d">%3$s</label><br><input type="text" class="regular-text" id="couturier-contact-email-label-%2$d" name="%4$s" value="%5$s" placeholder="%6$s" aria-describedby="couturier-contact-email-label-%2$d-description"><br><span class="description" id="couturier-contact-email-label-%2$d-description">%11$s</span></p><p><label for="couturier-contact-email-%2$d">%7$s</label><br><input type="email" class="regular-text" id="couturier-contact-email-%2$d" name="%8$s" value="%9$s" autocomplete="off"%10$s></p></fieldset></td></tr>',
                /* translators: %d : numéro de l'e-mail (1 ou 2). */
                esc_html( sprintf( __( 'E-mail %d', 'couturier' ), $index + 1 ) ),
                (int) $index,
                esc_html__( 'Libellé', 'couturier' ),
                esc_attr( $field( '[emails][' . $index . '][label]' ) ),
                esc_attr( $item['label'] ),
                esc_attr( $defaults[ $index ] ?? '' ),
                esc_html__( 'Adresse e-mail (vide : non affichée)', 'couturier' ),
                esc_attr( $field( '[emails][' . $index . '][email]' ) ),
                esc_attr( $item['email'] ),
                $invalid ? ' aria-invalid="true" aria-describedby="' . esc_attr( 'setting-error-email-' . $index ) . '"' : '',
                /* translators: %s : libellé par défaut de l'e-mail (« Auto-école »). */
                esc_html( sprintf( __( 'Facultatif : si aucun libellé n\'est saisi, « %s » est affiché.', 'couturier' ), $defaults[ $index ] ?? '' ) )
            );
        }

        // Horaires : un créneau par jour.
        printf(
            '<tr><th scope="row">%1$s</th><td><p class="description" id="couturier-hours-description">%2$s</p>',
            esc_html__( 'Horaires d\'accueil', 'couturier' ),
            esc_html__( 'Un créneau par jour, à l\'heure du site. Les jours consécutifs aux mêmes horaires sont regroupés à l\'affichage (« Lundi – vendredi »), et le badge « Ouvert · ferme à … » est calculé à partir de ces horaires. Un jour sans horaire est affiché « Fermé ».', 'couturier' )
        );
        printf(
            '<table class="widefat striped couturier-hours" aria-describedby="couturier-hours-description"><thead><tr><th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th></tr></thead><tbody>',
            esc_html__( 'Jour', 'couturier' ),
            esc_html__( 'Fermé', 'couturier' ),
            esc_html__( 'Ouverture', 'couturier' ),
            esc_html__( 'Fermeture', 'couturier' )
        );

        foreach ( Footer::day_names() as $day => $names ) {
            $slot    = $contact['hours'][ $day ];
            $invalid = in_array( 'hours-' . $day, $errors, true )
                ? ' aria-invalid="true" aria-describedby="' . esc_attr( 'setting-error-hours-' . $day ) . '"'
                : '';

            printf(
                '<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s" value="1"%3$s><span class="screen-reader-text"> %4$s</span></label></td><td><input type="time" name="%5$s" value="%6$s" aria-label="%7$s"%8$s></td><td><input type="time" name="%9$s" value="%10$s" aria-label="%11$s"%8$s></td></tr>',
                esc_html( mb_strtoupper( mb_substr( $names[0], 0, 1 ) ) . mb_substr( $names[0], 1 ) ),
                esc_attr( $field( '[hours][' . $day . '][closed]' ) ),
                checked( null === $slot, true, false ),
                /* translators: %s : jour de la semaine (« lundi »). */
                esc_html( sprintf( __( 'Fermé le %s', 'couturier' ), $names[0] ) ),
                esc_attr( $field( '[hours][' . $day . '][open]' ) ),
                esc_attr( $slot['open'] ?? '' ),
                /* translators: %s : jour de la semaine (« lundi »). */
                esc_attr( sprintf( __( 'Ouverture le %s', 'couturier' ), $names[0] ) ),
                $invalid,
                esc_attr( $field( '[hours][' . $day . '][close]' ) ),
                esc_attr( $slot['close'] ?? '' ),
                /* translators: %s : jour de la semaine (« lundi »). */
                esc_attr( sprintf( __( 'Fermeture le %s', 'couturier' ), $names[0] ) )
            );
        }

        echo '</tbody></table></td></tr>';
        echo '</tbody></table>';
    }

    /** Onglet des réseaux sociaux : tableau réordonnable. */
    private function render_social_tab(): void {
        $errors = array_column( get_settings_errors( Footer::OPTION ), 'code' );

        echo '<h2>' . esc_html__( 'Réseaux sociaux', 'couturier' ) . '</h2>';
        echo '<p id="couturier-social-description">' . esc_html__( 'Pastilles affichées en bas du pied de page, dans cet ordre. Adresse complète de chaque page (https://…) : un réseau sans adresse, ou désactivé, n\'est pas affiché.', 'couturier' ) . '</p>';

        $this->open_table(
            'couturier-social',
            'couturier-social-description',
            [ 'column-network' => __( 'Réseau', 'couturier' ), '' => __( 'Adresse', 'couturier' ) ],
            /* translators: %d : nouvelle position du réseau social. */
            __( 'Réseau déplacé en position %d.', 'couturier' ),
            ''
        );

        foreach ( Footer::networks() as $index => $network ) {
            $this->render_network( $index + 1, $network, in_array( 'social-' . $network['network'], $errors, true ) );
        }

        echo '</tbody></table>';

        // Annonces des déplacements.
        echo '<p class="screen-reader-text" role="status" id="couturier-footer-status"></p>';
    }

    /** Onglet du copyright. */
    private function render_copyright_tab(): void {
        echo '<h2>' . esc_html__( 'Copyright', 'couturier' ) . '</h2>';
        echo '<table class="form-table" role="presentation"><tbody>';
        printf(
            '<tr><th scope="row"><label for="couturier-footer-copyright">%1$s</label></th><td><input type="text" class="regular-text" id="couturier-footer-copyright" name="%2$s" value="%3$s" placeholder="%4$s" aria-describedby="couturier-footer-copyright-description"><p class="description" id="couturier-footer-copyright-description">%5$s</p></td></tr>',
            esc_html__( 'Texte', 'couturier' ),
            esc_attr( Footer::OPTION . '[copyright]' ),
            esc_attr( Footer::settings()['copyright'] ),
            esc_attr( Footer::default_copyright() ),
            esc_html__( 'Affiché après « © » et l\'année en cours, mise à jour automatiquement. Facultatif : le texte grisé s\'affiche si le champ est vide.', 'couturier' )
        );
        echo '</tbody></table>';
    }

    /**
     * Ouvre un tableau réordonnable : en-têtes (n° et poignée, colonnes propres,
     * « Activer », « Supprimer » si les lignes peuvent l'être) et `<tbody>` qui porte
     * les annonces du script.
     *
     * @param string                $id          Identifiant du `<tbody>`.
     * @param string                $description Identifiant du paragraphe qui décrit le tableau.
     * @param array<string, string> $columns     Colonnes propres : classe => intitulé.
     * @param string                $moved       Annonce d'un déplacement (`%d` : nouvelle position).
     * @param string                $removed     Annonce d'un retrait ('' : pas de retrait, ni de colonne).
     */
    private function open_table( string $id, string $description, array $columns, string $moved, string $removed ): void {
        printf(
            '<table class="widefat striped couturier-sortable" aria-describedby="%1$s"><thead><tr><th scope="col" class="column-number">%2$s</th>',
            esc_attr( $description ),
            esc_html_x( 'N°', 'position dans la liste', 'couturier' )
        );

        foreach ( $columns as $class => $label ) {
            printf( '<th scope="col"%1$s>%2$s</th>', '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '', esc_html( $label ) );
        }

        printf(
            '<th scope="col" class="column-enabled">%1$s</th>%2$s</tr></thead><tbody id="%3$s" class="couturier-sortable__body" data-moved="%4$s" data-removed="%5$s">',
            esc_html__( 'Activer', 'couturier' ),
            '' !== $removed ? '<th scope="col" class="column-actions"><span class="screen-reader-text">' . esc_html__( 'Supprimer', 'couturier' ) . '</span></th>' : '',
            esc_attr( $id ),
            esc_attr( $moved ),
            esc_attr( $removed )
        );
    }

    /**
     * Affiche une certification, en une ligne du tableau : position, logo et bouton
     * de choix, lien, interrupteur, boutons de déplacement et de retrait.
     *
     * La position est l'en-tête de la ligne (`<th scope="row">`) : un lecteur d'écran
     * l'annonce avec chaque champ et chaque bouton, qui n'ont donc pas à la répéter.
     *
     * @param string $key      Clé unique des identifiants de la ligne (`ROW_KEY` dans le gabarit).
     * @param int    $number   Position affichée (0 dans le gabarit : le script la renseigne).
     * @param int    $image_id Image de la médiathèque, 0 si aucune.
     * @param string $url      Lien facultatif.
     * @param bool   $enabled  Certification affichée sur le site.
     */
    private function render_certification( string $key, int $number, int $image_id, string $url, bool $enabled ): void {
        $has_image = Footer::is_valid_image( $image_id );
        $alt       = $has_image ? trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) : '';
        $field     = Footer::OPTION . '[certifications]';

        echo '<tr class="couturier-sortable__row">';

        printf(
            '<th scope="row" class="column-number"><span class="screen-reader-text">%1$s </span><span class="couturier-sortable__number">%2$s</span>%3$s</th>',
            esc_html__( 'Certification', 'couturier' ),
            esc_html( $number > 0 ? (string) $number : '' ),
            $this->handle() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé par handle().
        );

        // Logo : aperçu, identifiant posté, bouton de choix, avertissement d'alt manquant.
        echo '<td class="column-logo"><div class="couturier-certification__logo"><div class="couturier-certification__preview">';
        echo $has_image
            ? wp_get_attachment_image( $image_id, 'medium', false, [ 'alt' => '' ] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML du core.
            : '<em>' . esc_html__( 'Aucune image', 'couturier' ) . '</em>';
        echo '</div>';

        printf(
            '<input type="hidden" class="couturier-certification__image-id" name="%1$s" value="%2$s">',
            esc_attr( $field . '[image_id][]' ),
            esc_attr( $has_image ? (string) $image_id : '' )
        );

        printf(
            '<button type="button" class="button button-small couturier-certification__choose">%s</button></div>',
            esc_html( $has_image ? __( 'Changer', 'couturier' ) : __( 'Choisir', 'couturier' ) )
        );

        // Avertissement non bloquant : sans texte alternatif, le titre de l'image le remplace.
        printf(
            '<p class="description couturier-certification__alt-warning"%1$s>%2$s <a href="%3$s">%4$s</a></p></td>',
            $has_image && '' === $alt ? '' : ' hidden',
            esc_html__( 'Sans texte alternatif :', 'couturier' ),
            esc_url( $has_image ? (string) get_edit_post_link( $image_id ) : '' ),
            esc_html__( 'le renseigner', 'couturier' )
        );

        printf(
            '<td><label for="couturier-certification-url-%1$s" class="screen-reader-text">%2$s</label><input type="url" class="large-text" id="couturier-certification-url-%1$s" name="%3$s" value="%4$s" placeholder="https://"></td>',
            esc_attr( $key ),
            esc_html__( 'Lien (facultatif)', 'couturier' ),
            esc_attr( $field . '[url][]' ),
            esc_attr( $url )
        );

        $this->render_toggle( $field . '[enabled][]', $enabled );

        printf(
            '<td class="column-actions"><button type="button" class="button-link button-link-delete couturier-sortable__remove">%s</button></td>',
            esc_html__( 'Supprimer', 'couturier' )
        );

        echo '</tr>';
    }

    /**
     * Affiche un réseau social, en une ligne du tableau : position, icône et nom
     * (en-tête de la ligne), adresse, interrupteur, boutons de déplacement.
     *
     * @param int                                                          $number  Position affichée.
     * @param array{network: string, name: string, url: string, enabled: bool} $network Réseau.
     * @param bool                                                         $invalid Adresse refusée à la dernière sauvegarde.
     */
    private function render_network( int $number, array $network, bool $invalid ): void {
        $field = Footer::OPTION . '[social]';
        $icon  = get_theme_file_path( 'resources/views/partials/footer/icons/' . $network['network'] . '.svg' );

        printf(
            '<tr class="couturier-sortable__row"><td class="column-number"><span class="couturier-sortable__number">%1$s</span>%6$s</td><th scope="row" class="column-network"><span class="couturier-network">%2$s%3$s</span><input type="hidden" name="%4$s" value="%5$s"></th>',
            esc_html( (string) $number ),
            is_readable( $icon ) ? (string) file_get_contents( $icon ) : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icône du thème, décorative (aria-hidden).
            esc_html( $network['name'] ),
            esc_attr( $field . '[network][]' ),
            esc_attr( $network['network'] ),
            $this->handle() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé par handle().
        );

        printf(
            '<td><label for="couturier-social-url-%1$s" class="screen-reader-text">%2$s</label><input type="url" class="large-text" id="couturier-social-url-%1$s" name="%3$s" value="%4$s" placeholder="https://" autocomplete="url"%5$s></td>',
            esc_attr( $network['network'] ),
            esc_html__( 'Adresse', 'couturier' ),
            esc_attr( $field . '[url][]' ),
            esc_attr( $network['url'] ),
            $invalid ? ' aria-invalid="true" aria-describedby="' . esc_attr( 'setting-error-social-' . $network['network'] ) . '"' : ''
        );

        $this->render_toggle( $field . '[enabled][]', $network['enabled'] );

        echo '</tr>';
    }

    /**
     * Cellule « Activer » : interrupteur (case `role="switch"`, nommée « Activer »),
     * état « Oui » / « Non » affiché à côté, masqué aux lecteurs d'écran qui
     * l'annoncent déjà. La case n'a pas de `name` : le script recopie son état dans
     * le champ caché posté.
     *
     * @param string $name    Nom du champ caché posté.
     * @param bool   $enabled État.
     */
    private function render_toggle( string $name, bool $enabled ): void {
        printf(
            '<td class="column-enabled"><input type="hidden" class="couturier-sortable__enabled" name="%1$s" value="%2$s"><label><input type="checkbox" role="switch" class="couturier-sortable__toggle"%3$s><span class="screen-reader-text">%4$s</span> <span class="couturier-sortable__state" aria-hidden="true">%5$s</span></label></td>',
            esc_attr( $name ),
            $enabled ? '1' : '0',
            checked( $enabled, true, false ),
            esc_html__( 'Activer', 'couturier' ),
            esc_html( $enabled ? __( 'Oui', 'couturier' ) : __( 'Non', 'couturier' ) )
        );
    }

    /**
     * Poignée « ≡ » de déplacement, posée après le numéro de la ligne, et son menu.
     *
     * Trois usages (cf. `footer-settings.js`) : on la fait glisser pour déposer la
     * ligne ailleurs ; au clavier, les flèches ↑ ↓ déplacent la ligne ; un clic ouvre
     * un menu « Monter / Descendre / Mettre en premier / Mettre en dernier ».
     *
     * @return string HTML échappé.
     */
    private function handle(): string {
        $html = sprintf(
            '<button type="button" class="couturier-sortable__handle" aria-haspopup="menu" aria-expanded="false" title="%1$s"><span class="dashicons dashicons-menu" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span></button><div class="couturier-sortable__menu" role="menu" hidden>',
            esc_attr__( 'Glisser pour déplacer, ou cliquer', 'couturier' ),
            esc_html__( 'Déplacer', 'couturier' )
        );

        foreach ( [
            'up'    => __( 'Monter', 'couturier' ),
            'down'  => __( 'Descendre', 'couturier' ),
            'first' => __( 'Mettre en premier', 'couturier' ),
            'last'  => __( 'Mettre en dernier', 'couturier' ),
        ] as $action => $label ) {
            $html .= sprintf(
                '<button type="button" role="menuitem" tabindex="-1" data-move="%1$s">%2$s</button>',
                esc_attr( $action ),
                esc_html( $label )
            );
        }

        return $html . '</div>';
    }

    /**
     * Adresse web http(s) valide, ou chaîne vide.
     *
     * `esc_url_raw()` écarte les autres schémas (`javascript:`…) et complète une
     * adresse sans schéma (`www.exemple.fr` → `http://www.exemple.fr`).
     */
    private function sanitize_url( string $url ): string {
        if ( '' === $url ) {
            return '';
        }

        $clean = esc_url_raw( $url, [ 'http', 'https' ] );

        return false !== filter_var( $clean, FILTER_VALIDATE_URL ) ? $clean : '';
    }
}
