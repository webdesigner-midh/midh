<?php
/**
 * Plugin Name: MIDH Headless Core
 * Plugin URI: https://midh-ci.org
 * Description: Extension officielle du Mouvement Ivoirien des Droits Humains (MIDH) - Version 2.2.3 : MIDH Workspace SaaS (nouveau design moderne + favicon MIDH), fiabilisation complète des uploads Galerie & Documents (wp_enqueue_media, noms WebP uniques, URLs PDF accentuées), contrôle Anti-Publicités activable/désactivable, tableaux de bord & menus par rôle (Admin, Éditeur, Auteur, Contributeur avec workflow de validation), images mises en avant REST et métadonnées complètes.
 * Version: 2.2.3
 * Author: MIDH Tech & Architecture
 * Author URI: https://midh-ci.org
 * License: GPL-2.0+
 * Text Domain: midh-headless
 */

if (!defined('ABSPATH')) {
    exit; // Sécurité : empêcher l'accès direct
}

if (!class_exists('MIDH_Headless_Core')) :

class MIDH_Headless_Core {

    public function __construct() {
        // Forcer le conteneur du tableau de bord sur 1 colonne pleine largeur pour la grille 2x2
        add_filter('get_user_option_screen_layout_dashboard', function() { return 1; });

        // Initialisation des Custom Post Types et Taxonomies
        add_action('init', array($this, 'register_content_types'));
        add_action('init', array($this, 'register_meta_fields'));
        add_action('init', array($this, 'setup_midh_roles'));

        // Initialisation de l'API REST personnalisée
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // Sécurité et CORS
        add_action('rest_api_init', array($this, 'apply_security_and_cors'), 15);
        add_action('init', array($this, 'harden_wordpress_security'));

        // Menu d'administration des réglages du MIDH
        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));

        // Webhook de revalidation Next.js lors de la publication
        add_action('save_post', array($this, 'trigger_nextjs_revalidation'), 10, 3);
        add_action('updated_option', array($this, 'trigger_nextjs_settings_revalidation'), 10, 3);

        // Conversion automatique de toutes les images importées en WebP
        add_filter('image_editor_output_format', array($this, 'force_webp_output_format'));
        add_filter('wp_editor_set_quality', array($this, 'optimize_webp_quality'), 10, 2);
        add_filter('wp_handle_upload', array($this, 'convert_uploaded_image_to_webp'));

        // Personnalisation complète de l'interface Admin & Login (MIDH Workspace SaaS)
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_theme'));
        add_action('login_enqueue_scripts', array($this, 'enqueue_login_theme'));
        add_action('admin_head', array($this, 'inject_midh_admin_favicon'), 1);
        add_action('login_head', array($this, 'inject_midh_admin_favicon'), 1);
        add_filter('admin_body_class', array($this, 'add_midh_workspace_body_classes'));
        add_filter('login_headerurl', array($this, 'custom_login_logo_url'));
        add_filter('login_headertext', array($this, 'custom_login_logo_title'));
        add_action('admin_bar_menu', array($this, 'customize_admin_bar'), 999);
        add_filter('admin_footer_text', array($this, 'custom_admin_footer_text'));
        add_filter('update_footer', '__return_empty_string', 11);
        add_action('wp_dashboard_setup', array($this, 'setup_midh_dashboard_hub'), 999);

        // RBAC par rôle, workflow de validation Contributeur & bouclier Anti-Publicités activable
        add_action('admin_menu', array($this, 'filter_menus_by_role'), 999);
        add_action('current_screen', array($this, 'block_unauthorized_admin_screens'));
        add_filter('wp_insert_post_data', array($this, 'enforce_contributor_pending_workflow'), 10, 2);
        add_action('admin_post_midh_toggle_ads', array($this, 'handle_toggle_admin_ads'));
        add_action('in_admin_header', array($this, 'suppress_third_party_admin_ads'), 1000);
        add_action('add_meta_boxes', array($this, 'hide_promo_metaboxes_for_non_admins'), 999);

        // Boîtes de métadonnées personnalisées pour Projets, Documents & Équipe
        add_action('add_meta_boxes', array($this, 'register_midh_meta_boxes'));
        add_action('save_post_midh_project', array($this, 'save_midh_project_meta_box'), 10, 2);
        add_action('save_post_midh_document', array($this, 'save_midh_document_meta_box'), 10, 2);
        add_action('save_post_midh_team', array($this, 'save_midh_team_meta_box'), 10, 2);
        add_action('save_post_midh_slide', array($this, 'save_midh_slide_meta_box'), 10, 2);
        add_filter('manage_midh_slide_posts_columns', array($this, 'customize_slide_columns'));
        add_action('manage_midh_slide_posts_custom_column', array($this, 'render_slide_custom_column'), 10, 2);

        // Boîte de métadonnées et colonnes pour Galerie Photo & Vidéo MIDH
        add_action('save_post_midh_gallery', array($this, 'save_midh_gallery_meta_box'), 10, 2);
        add_filter('manage_midh_gallery_posts_columns', array($this, 'customize_gallery_columns'));
        add_action('manage_midh_gallery_posts_custom_column', array($this, 'render_gallery_custom_column'), 10, 2);
        add_action('admin_notices', array($this, 'render_gallery_admin_notice'));
        add_action('admin_post_midh_seed_gallery', array($this, 'handle_seed_gallery_photos'));
        add_action('admin_init', array($this, 'maybe_auto_seed_gallery'));

        // Sauvegarde des métadonnées pour Dons & Mécénat MIDH
        add_action('save_post_midh_donation', array($this, 'save_midh_donation_meta_box'), 10, 2);

        add_filter('enter_title_here', array($this, 'custom_enter_title_placeholder'), 10, 2);
        add_filter('use_block_editor_for_post_type', array($this, 'disable_gutenberg_for_team'), 10, 2);

        // Personnalisation avancée de l'interface du Newsroom Studio (Articles & Publications)
        add_filter('manage_posts_columns', array($this, 'customize_article_columns'), 999);
        add_action('manage_posts_custom_column', array($this, 'render_article_custom_column'), 10, 2);
        add_filter('manage_edit-post_sortable_columns', array($this, 'sortable_article_columns'));
        add_action('pre_get_posts', array($this, 'sort_articles_by_views'));
        add_filter('post_row_actions', array($this, 'customize_article_row_actions'), 10, 2);
        add_action('all_admin_notices', array($this, 'render_newsroom_header_banner'));
        add_action('admin_head-edit.php', array($this, 'inject_articles_table_fix_css'));

        // Gestion des Abonnés Newsletter MIDH & Export Excel/CSV
        add_filter('manage_midh_subscriber_posts_columns', array($this, 'customize_subscriber_columns'));
        add_action('manage_midh_subscriber_posts_custom_column', array($this, 'render_subscriber_custom_column'), 10, 2);
        add_action('manage_posts_extra_tablenav', array($this, 'render_subscriber_export_button'));
        add_action('admin_post_midh_export_subscribers', array($this, 'export_subscribers_csv'));

        // Diffusion de Newsletter & Campagnes e-mails MIDH
        add_action('admin_menu', array($this, 'register_newsletter_campaign_menu'));
        add_action('admin_post_midh_send_newsletter_campaign', array($this, 'handle_send_newsletter_campaign'));

        // Gestion des Candidatures Bénévoles MIDH
        add_action('save_post_midh_volunteer', array($this, 'save_midh_volunteer_meta_box'), 10, 2);
        add_filter('manage_midh_volunteer_posts_columns', array($this, 'customize_volunteer_columns'));
        add_action('manage_midh_volunteer_posts_custom_column', array($this, 'render_volunteer_custom_column'), 10, 2);
        add_action('manage_posts_extra_tablenav', array($this, 'render_volunteer_export_button'));
        add_action('admin_post_midh_export_volunteers', array($this, 'export_volunteers_csv'));

        // Gestion de l'historique des Dons & Mécénat MIDH
        add_filter('manage_midh_donation_posts_columns', array($this, 'customize_donation_columns'));
        add_action('manage_midh_donation_posts_custom_column', array($this, 'render_donation_custom_column'), 10, 2);
        add_action('manage_posts_extra_tablenav', array($this, 'render_donation_export_button'));
        add_action('admin_post_midh_export_donations', array($this, 'export_donations_csv'));

        // Redirection du bouton "Voir l'article" / Prévisualisation vers le frontend Next.js sur Vercel
        add_filter('preview_post_link', array($this, 'filter_headless_preview_link'), 10, 2);
        add_filter('post_link', array($this, 'filter_headless_post_link'), 10, 2);
        add_filter('post_type_link', array($this, 'filter_headless_post_type_link'), 10, 2);
        add_filter('post_updated_messages', array($this, 'filter_headless_updated_messages'));
        add_filter('get_sample_permalink_html', array($this, 'filter_headless_sample_permalink_html'), 10, 5);
        add_action('template_redirect', array($this, 'redirect_to_frontend_vercel'));

        // Colonnes personnalisées & actions pour Partenaires MIDH
        add_filter('manage_midh_partner_posts_columns', array($this, 'customize_partner_columns'));
        add_action('manage_midh_partner_posts_custom_column', array($this, 'render_partner_custom_column'), 10, 2);
        add_filter('post_row_actions', array($this, 'customize_partner_row_actions'), 10, 2);
    }

    /**
     * 1. Enregistrement des Custom Post Types et Taxonomies
     */
    public function register_content_types() {
        // A. CPT : Projets & Programmes opérationnels
        register_post_type('midh_project', array(
            'labels' => array(
                'name'               => __('Projets & Programmes', 'midh-headless'),
                'singular_name'      => __('Projet', 'midh-headless'),
                'add_new'            => __('Ajouter un projet', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouveau projet', 'midh-headless'),
                'edit_item'          => __('Modifier le projet', 'midh-headless'),
                'all_items'          => __('Tous les projets', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_project',
            'menu_icon'    => 'dashicons-clipboard',
            'supports'     => array('title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields'),
            'has_archive'  => true,
            'rewrite'      => array('slug' => 'projets'),
        ));

        // B. CPT : Documents & Rapports PDF
        register_post_type('midh_document', array(
            'labels' => array(
                'name'               => __('Documents & Rapports', 'midh-headless'),
                'singular_name'      => __('Document', 'midh-headless'),
                'add_new'            => __('Ajouter un document', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouveau rapport/document', 'midh-headless'),
                'edit_item'          => __('Modifier le document', 'midh-headless'),
                'all_items'          => __('Tous les documents', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_document',
            'menu_icon'    => 'dashicons-pdf',
            'supports'     => array('title', 'editor', 'excerpt', 'thumbnail', 'custom-fields'),
            'has_archive'  => true,
            'rewrite'      => array('slug' => 'documents'),
        ));

        // C. CPT : Membres de l'Équipe & Organigramme
        register_post_type('midh_team', array(
            'labels' => array(
                'name'               => __('Équipe & Gouvernance', 'midh-headless'),
                'singular_name'      => __('Membre de l\'équipe', 'midh-headless'),
                'add_new'            => __('Ajouter un membre', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouveau responsable', 'midh-headless'),
                'edit_item'          => __('Modifier le membre', 'midh-headless'),
                'all_items'          => __('Tous les membres', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_team',
            'menu_icon'    => 'dashicons-groups',
            'supports'     => array('title', 'thumbnail', 'page-attributes', 'custom-fields'),
        ));

        // D. CPT : Partenaires Institutionnels
        register_post_type('midh_partner', array(
            'labels' => array(
                'name'               => __('Partenaires', 'midh-headless'),
                'singular_name'      => __('Partenaire', 'midh-headless'),
                'add_new'            => __('Ajouter un partenaire', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouveau partenaire', 'midh-headless'),
                'edit_item'          => __('Modifier le partenaire', 'midh-headless'),
                'all_items'          => __('Tous les partenaires', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_partner',
            'menu_icon'    => 'dashicons-businessperson',
            'supports'     => array('title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'),
            'has_archive'  => true,
            'rewrite'      => array('slug' => 'partenaires'),
        ));

        // E. CPT : Diapositives du Carrousel d'Accueil
        register_post_type('midh_slide', array(
            'labels' => array(
                'name'               => __('Diapositives Accueil', 'midh-headless'),
                'singular_name'      => __('Diapositive', 'midh-headless'),
                'add_new'            => __('Ajouter une diapositive', 'midh-headless'),
                'add_new_item'       => __('Ajouter une nouvelle diapositive', 'midh-headless'),
                'edit_item'          => __('Modifier la diapositive', 'midh-headless'),
                'all_items'          => __('Toutes les diapositives', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_slide',
            'menu_icon'    => 'dashicons-images-alt2',
            'supports'     => array('title', 'thumbnail', 'page-attributes', 'custom-fields'),
            'menu_position'=> 24,
        ));

        // F. CPT : Galerie Photo & Vidéo MIDH (pointé dans la barre latérale)
        register_post_type('midh_gallery', array(
            'labels' => array(
                'name'               => __('Galerie Photo & Vidéo MIDH', 'midh-headless'),
                'singular_name'      => __('Média Galerie', 'midh-headless'),
                'add_new'            => __('Ajouter un média', 'midh-headless'),
                'add_new_item'       => __('Ajouter une photo ou vidéo', 'midh-headless'),
                'edit_item'          => __('Modifier le média', 'midh-headless'),
                'all_items'          => __('Tous les médias', 'midh-headless'),
                'menu_name'          => __('Galerie Photo & Vidéo MIDH', 'midh-headless'),
            ),
            'public'       => true,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'rest_base'    => 'midh_gallery',
            'menu_icon'    => 'dashicons-format-gallery',
            'menu_position'=> 25,
            'supports'     => array('title', 'thumbnail', 'page-attributes', 'custom-fields'),
        ));

        // Taxonomie : Catégories de la Galerie MIDH
        register_taxonomy('midh_gallery_cat', array('midh_gallery'), array(
            'labels' => array(
                'name'          => __('Catégories de la Galerie', 'midh-headless'),
                'singular_name' => __('Catégorie de la Galerie', 'midh-headless'),
                'add_new_item'  => __('Ajouter une catégorie', 'midh-headless'),
                'all_items'     => __('Toutes les catégories', 'midh-headless'),
            ),
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'query_var'         => true,
            'rewrite'           => array('slug' => 'categorie-galerie'),
        ));

        // Taxonomie : Domaines d'action (8 thématiques)
        register_taxonomy('midh_domain', array('midh_project', 'post'), array(
            'labels' => array(
                'name'          => __('Domaines d\'action', 'midh-headless'),
                'singular_name' => __('Domaine d\'action', 'midh-headless'),
            ),
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'query_var'         => true,
            'rewrite'           => array('slug' => 'domaine'),
        ));

        // G. CPT : Abonnés Newsletter MIDH
        register_post_type('midh_subscriber', array(
            'labels' => array(
                'name'               => __('Abonnés Newsletter', 'midh-headless'),
                'singular_name'      => __('Abonné', 'midh-headless'),
                'add_new'            => __('Ajouter un abonné', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouvel abonné', 'midh-headless'),
                'edit_item'          => __('Modifier l\'abonné', 'midh-headless'),
                'all_items'          => __('Tous les abonnés', 'midh-headless'),
                'menu_name'          => __('Abonnés Newsletter', 'midh-headless'),
                'search_items'       => __('Rechercher un e-mail', 'midh-headless'),
                'not_found'          => __('Aucun abonné trouvé', 'midh-headless'),
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'menu_icon'    => 'dashicons-email-alt',
            'menu_position'=> 26,
            'supports'     => array('title'),
        ));

        // H. CPT : Historique des Dons & Mécénat MIDH
        register_post_type('midh_donation', array(
            'labels' => array(
                'name'               => __('Historique des Dons', 'midh-headless'),
                'singular_name'      => __('Don', 'midh-headless'),
                'add_new'            => __('Enregistrer un don', 'midh-headless'),
                'add_new_item'       => __('Ajouter un nouveau don', 'midh-headless'),
                'edit_item'          => __('Détails du don', 'midh-headless'),
                'all_items'          => __('Historique des dons', 'midh-headless'),
                'menu_name'          => __('Dons & Mécénat', 'midh-headless'),
                'search_items'       => __('Rechercher un donateur ou référence', 'midh-headless'),
                'not_found'          => __('Aucun don enregistré', 'midh-headless'),
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'menu_icon'    => 'dashicons-heart',
            'menu_position'=> 27,
            'supports'     => array('title'),
        ));

        // I. CPT : Candidatures Bénévoles MIDH
        register_post_type('midh_volunteer', array(
            'labels' => array(
                'name'               => __('Candidatures Bénévoles', 'midh-headless'),
                'singular_name'      => __('Bénévole', 'midh-headless'),
                'add_new'            => __('Ajouter un bénévole', 'midh-headless'),
                'add_new_item'       => __('Ajouter une nouvelle candidature', 'midh-headless'),
                'edit_item'          => __('Détails du bénévole', 'midh-headless'),
                'all_items'          => __('Toutes les candidatures', 'midh-headless'),
                'menu_name'          => __('🤝 Bénévolat (MIDH)', 'midh-headless'),
                'search_items'       => __('Rechercher un candidat, email ou localité', 'midh-headless'),
                'not_found'          => __('Aucune candidature trouvée', 'midh-headless'),
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'menu_icon'    => 'dashicons-groups',
            'menu_position'=> 28,
            'supports'     => array('title'),
        ));
    }

    /**
     * 2. Enregistrement des Meta Fields exposés dans l'API REST
     */
    public function register_meta_fields() {
        // Projets
        $project_metas = array('status', 'status_label', 'domain', 'period', 'location', 'cover_image');
        foreach ($project_metas as $key) {
            register_post_meta('midh_project', $key, array(
                'show_in_rest' => true,
                'single'       => true,
                'type'         => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ));
        }

        // Documents
        $doc_metas = array('file_url', 'file_size', 'file_format', 'category', 'category_label', 'publication_date');
        foreach ($doc_metas as $key) {
            register_post_meta('midh_document', $key, array(
                'show_in_rest' => true,
                'single'       => true,
                'type'         => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ));
        }

        // Équipe
        $team_metas = array('role', 'photo_url', 'biography', 'email', 'linkedin', 'twitter', 'mandate_status', 'mandate_period');
        foreach ($team_metas as $key) {
            register_post_meta('midh_team', $key, array(
                'show_in_rest' => true,
                'single'       => true,
                'type'         => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ));
        }

        // Partenaires
        $partner_metas = array('type', 'type_label', 'website_url', 'description');
        foreach ($partner_metas as $key) {
            register_post_meta('midh_partner', $key, array(
                'show_in_rest' => true,
                'single'       => true,
                'type'         => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ));
        }

        // Galerie Photo & Vidéo MIDH
        $gallery_metas = array(
            'media_type', 'media_url', 'video_url', 'video_embed', 'video_duration', 'video_source',
            'category_name', 'location', 'event_date', 'show_on_home', 'description'
        );
        foreach ($gallery_metas as $key) {
            register_post_meta('midh_gallery', $key, array(
                'show_in_rest' => true,
                'single'       => true,
                'type'         => 'string',
            ));
        }

        // Articles & Publications : Compteur de vues
        register_post_meta('post', 'midh_post_views', array(
            'show_in_rest' => true,
            'single'       => true,
            'type'         => 'integer',
            'default'      => 0,
            'sanitize_callback' => 'absint',
        ));
    }

    /**
     * 3. Endpoints REST API personnalisés pour le MIDH
     */
    public function register_rest_routes() {
        // Exposer directement l'URL de l'image mise en avant sur tous les contenus publics
        // (évite les erreurs 401 sur /wp/v2/media pour les pièces jointes attachées aux CPT)
        register_rest_field(
            array('post', 'midh_project', 'midh_partner', 'midh_document', 'midh_team'),
            'featured_image_url',
            array(
                'get_callback' => function ($object) {
                    $post_id = isset($object['id']) ? (int) $object['id'] : 0;
                    if (!$post_id) {
                        return '';
                    }
                    $url = get_the_post_thumbnail_url($post_id, 'large');
                    if (!$url) {
                        $url = get_the_post_thumbnail_url($post_id, 'full');
                    }
                    if (!$url) {
                        $thumb_id = get_post_thumbnail_id($post_id);
                        if ($thumb_id) {
                            $url = wp_get_attachment_url($thumb_id);
                        }
                    }
                    return $url ? esc_url_raw($url) : '';
                },
                'schema' => array(
                    'description' => 'URL directe de l\'image mise en avant',
                    'type'        => 'string',
                    'context'     => array('view', 'edit'),
                ),
            )
        );

        register_rest_route('midh/v1', '/options', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_site_options_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/domains', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_domains_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/sections', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_sections_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/slides', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_slides_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/documents', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_documents_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/team', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_team_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/gallery', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_gallery_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/repair-and-sync', array(
            'methods'             => array('GET', 'POST'),
            'callback'            => array($this, 'repair_and_sync_endpoint'),
            'permission_callback' => array($this, 'check_bridge_permission'),
        ));

        register_rest_route('midh/v1', '/bridge', array(
            'methods'             => array('GET', 'POST'),
            'callback'            => array($this, 'bridge_command_endpoint'),
            'permission_callback' => array($this, 'check_bridge_permission'),
        ));

        register_rest_route('midh/v1', '/newsletter/subscribe', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'register_newsletter_subscriber_endpoint'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('midh/v1', '/newsletter/subscribers', array(
            'methods'             => 'GET',
            'callback'            => array($this, 'get_subscribers_endpoint'),
            'permission_callback' => array($this, 'check_bridge_permission'),
        ));

        // Enregistrement sécurisé des dons en ligne depuis Next.js
        register_rest_route('midh/v1', '/donations/record', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'register_donation_endpoint'),
            'permission_callback' => array($this, 'check_donation_record_permission'),
        ));

        // Enregistrement des candidatures bénévoles depuis Next.js
        register_rest_route('midh/v1', '/volunteers/submit', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'register_volunteer_endpoint'),
            'permission_callback' => '__return_true',
        ));

        // Consultation de la liste des bénévoles (sécurisée par clé pont)
        register_rest_route('midh/v1', '/volunteers/list', array(
            'methods'             => 'GET',
            'callback'            => array($this, 'get_volunteers_endpoint'),
            'permission_callback' => array($this, 'check_bridge_permission'),
        ));

        // Enregistrement du champ REST 'views' sur les articles WP standards (wp/v2/posts)
        register_rest_field('post', 'views', array(
            'get_callback' => function($post_arr) {
                $post_id = !empty($post_arr['id']) ? (int)$post_arr['id'] : 0;
                return $post_id ? (int) get_post_meta($post_id, 'midh_post_views', true) : 0;
            },
            'schema' => array(
                'description' => __('Nombre total de vues de l\'article', 'midh-headless'),
                'type'        => 'integer',
                'context'     => array('view', 'embed'),
            ),
        ));

        // Consultation et Incrémentation sécurisée des vues d'un article depuis Next.js
        register_rest_route('midh/v1', '/articles/(?P<id>\d+)/view', array(
            'methods'             => array('GET', 'POST'),
            'callback'            => array($this, 'handle_article_view_endpoint'),
            'permission_callback' => '__return_true',
            'args'                => array(
                'id' => array(
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));
    }

    /**
     * Gère la consultation (GET) et l'incrémentation (POST) du compteur de vues d'un article
     */
    public function handle_article_view_endpoint(WP_REST_Request $request) {
        $post_id = (int) $request->get_param('id');
        if (!$post_id || get_post_type($post_id) !== 'post' || get_post_status($post_id) !== 'publish') {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Article introuvable ou non publié.'
            ), 404);
        }

        $current_views = (int) get_post_meta($post_id, 'midh_post_views', true);

        // N'incrémente que si la requête est POST
        if ($request->get_method() === 'POST') {
            $current_views++;
            update_post_meta($post_id, 'midh_post_views', $current_views);
        }

        return new WP_REST_Response(array(
            'success' => true,
            'id'      => $post_id,
            'views'   => $current_views
        ), 200);
    }

    /**
     * Alias de rétro-compatibilité pour l'incrémentation
     */
    public function increment_article_view_endpoint(WP_REST_Request $request) {
        return $this->handle_article_view_endpoint($request);
    }

    public function get_site_options_endpoint() {
        return new WP_REST_Response(array(
            'organizationName' => get_option('midh_org_name', 'Mouvement Ivoirien des Droits Humains (MIDH)'),
            'creationDate'     => get_option('midh_creation_date', '08 octobre 2000'),
            'membersCount'     => get_option('midh_members_count', '300+'),
            'sectionsCount'    => get_option('midh_sections_count', 'Environ 20'),
            'address'          => get_option('midh_address', 'Abidjan, Cocody Angré, Carrefour les Oscars'),
            'phone'            => get_option('midh_phone', '+225 01 01 49 87 39'),
            'whatsapp'         => get_option('midh_whatsapp', '+225 01 01 49 87 39'),
            'email'            => get_option('midh_email', 'info@midh-ci.org'),
            'socialLinks'      => array(
                'facebook'  => get_option('midh_facebook', 'https://facebook.com/midh.ci'),
                'instagram' => get_option('midh_instagram', 'https://instagram.com/midh.ci'),
                'linkedin'  => get_option('midh_linkedin', 'https://linkedin.com/company/midh-ci'),
                'tiktok'    => get_option('midh_tiktok', 'https://tiktok.com/@midh.ci'),
                'youtube'   => get_option('midh_youtube', 'https://youtube.com/@midh-ci'),
            ),
            'institutional'    => array(
                'heroTag'      => get_option('midh_about_hero_tag', 'Présentation Institutionnelle'),
                'heroTitle'    => get_option('midh_about_hero_title', 'Fidèle aux valeurs de justice et de dignité depuis 2000.'),
                'heroSubtitle' => get_option('midh_about_hero_subtitle', 'Le Mouvement Ivoirien des Droits Humains (MIDH) est une organisation non gouvernementale laïque, indépendante et à but non lucratif, régie par la loi ivoirienne.'),
                'historyP1'    => get_option('midh_about_history_p1', 'Le Mouvement Ivoirien des Droits Humains (MIDH) a été fondé le 8 octobre 2000 en Côte d\'Ivoire par un collectif de juristes, d\'universitaires, de syndicalistes et de citoyens engagés, face aux défis majeurs de protection des libertés fondamentales et aux crises sociopolitiques de l\'époque.'),
                'historyP2'    => get_option('midh_about_history_p2', 'Dès sa création, le MIDH s\'est distingué par sa rigueur documentaire, son impartialité et son courage civique. L\'organisation a constamment maintenu une présence active de veille, d\'assistance judiciaire aux victimes et d\'interpellation des pouvoirs publics, sans jamais transiger sur son indépendance politique ou confessionnelle.'),
                'mission'      => get_option('midh_about_mission', 'Assurer la promotion, la protection et la défense des droits de l\'Homme reconnus, et œuvrer pour l\'effectivité des droits économiques, sociaux et culturels de chaque citoyen en Côte d\'Ivoire.'),
                'vision'       => get_option('midh_about_vision', 'Une société ivoirienne démocratique, équitable et pacifiée, où la dignité inhérente à toute personne humaine est garantie et protégée par un État de droit exemplaire.'),
                'values'       => get_option('midh_about_values', 'Indépendance, intégrité, solidarité, non-discrimination, vérité factuelle et engagement désintéressé au service des populations les plus vulnérables.'),
                'teamPhotoUrl' => get_option('midh_about_team_photo', '/images/midh-team-group.jpg'),
                'presidentWord' => array(
                    'title'             => get_option('midh_president_title', ''),
                    'badge'             => get_option('midh_president_badge', 'Message Institutionnel'),
                    'quote'             => get_option('midh_president_quote', ''),
                    'content'           => get_option('midh_president_content', ''),
                    'presidentName'     => get_option('midh_president_name', 'Me COULIBALY Brahima'),
                    'presidentRole'     => get_option('midh_president_role', "Président du Conseil d'Administration"),
                    'presidentSubRole'  => get_option('midh_president_subrole', 'Avocat au Barreau'),
                    'photoUrl'          => get_option('midh_president_photo', ''),
                    'imagePosition'     => get_option('midh_president_image_position', 'left'),
                    'signatureNote'     => get_option('midh_president_signature_note', "Mandat 2024 – Présent • Abidjan, Côte d'Ivoire"),
                ),
            ),
        ), 200);
    }

    public function get_domains_endpoint() {
        // Retourne les domaines officiels d'intervention du MIDH
        return new WP_REST_Response(array(
            array('id' => 'elections', 'number' => '1', 'title' => 'Élections', 'icon' => 'how_to_vote', 'shortDescription' => 'Observation du processus électoral, promotion du droit de vote et veille citoyenne.'),
            array('id' => 'bonne-gouvernance', 'number' => '2', 'title' => 'Bonne gouvernance', 'icon' => 'account_balance', 'shortDescription' => 'Suivi de la redevabilité institutionnelle et respect de l\'État de droit.'),
            array('id' => 'education', 'number' => '3', 'title' => 'Éducation', 'icon' => 'school', 'shortDescription' => 'Défense du droit à l\'éducation inclusive et sensibilisation civique.'),
            array('id' => 'sante', 'number' => '4', 'title' => 'Santé', 'icon' => 'medical_services', 'shortDescription' => 'Plaidoyer pour l\'accès aux soins de santé et respect des droits des malades.'),
            array('id' => 'lutte-contre-la-corruption', 'number' => '5', 'title' => 'Lutte contre la corruption', 'icon' => 'policy', 'shortDescription' => 'Dénonciation de la corruption et éducation à la probité civique.'),
            array('id' => 'violences-basees-sur-le-genre', 'number' => '6', 'title' => 'Violences basées sur le genre', 'icon' => 'escalator_warning', 'shortDescription' => 'Assistance juridique et psycho-médicale aux victimes de VBG.'),
            array('id' => 'environnement', 'number' => '7', 'title' => 'Environnement', 'icon' => 'forest', 'shortDescription' => 'Protection des droits des communautés riveraines et du cadre de vie.'),
            array('id' => 'securite-des-defenseures', 'number' => '8', 'title' => 'Sécurité numérique et physique des défenseur·es', 'icon' => 'security', 'shortDescription' => 'Protection et assistance d\'urgence aux défenseur·es des droits humains.'),
            array('id' => 'jeunesse', 'number' => '9', 'title' => 'Jeunesse', 'icon' => 'groups_3', 'shortDescription' => 'Promotion de la citoyenneté active, leadership des jeunes et prévention des violences.'),
            array('id' => 'autonomisation-des-femmes', 'number' => '10', 'title' => 'Autonomisation des femmes', 'icon' => 'diversity_2', 'shortDescription' => 'Droits économiques et sociaux, leadership féminin et égalité des chances.'),
            array('id' => 'protection-de-l-enfance', 'number' => '11', 'title' => 'Protection de l\'enfance', 'icon' => 'child_care', 'shortDescription' => 'Lutte contre le travail des enfants, protection juridique et accès à l\'état civil.'),
            array('id' => 'formation-professionnelle', 'number' => '12', 'title' => 'Formation professionnelle', 'icon' => 'engineering', 'shortDescription' => 'Appui aux compétences professionnelles, insertion des publics vulnérables et travail décent.'),
            array('id' => 'aide-humanitaire', 'number' => '13', 'title' => 'Aide humanitaire', 'icon' => 'volunteer_activism', 'shortDescription' => 'Secours civique d\'urgence, soutien psychosocial et matériel aux populations en crise.'),
            array('id' => 'agriculture', 'number' => '14', 'title' => 'Agriculture & Droits fonciers', 'icon' => 'agriculture', 'shortDescription' => 'Défense des droits des producteurs ruraux, médiation foncière et sécurité alimentaire.'),
        ), 200);
    }

    public function get_sections_endpoint() {
        return new WP_REST_Response(array(
            array('id' => 1, 'city' => 'Abidjan (Siège)', 'isHeadquarters' => true, 'activeStatus' => true),
            array('id' => 2, 'city' => 'Bouaké', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 3, 'city' => 'Daloa', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 4, 'city' => 'Gagnoa', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 5, 'city' => 'Korhogo', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 6, 'city' => 'San-Pédro', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 7, 'city' => 'Yamoussoukro', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 8, 'city' => 'Dimbokro', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 9, 'city' => 'Toumodi', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 10, 'city' => 'Odienné', 'isHeadquarters' => false, 'activeStatus' => true),
            array('id' => 11, 'city' => 'Katiola', 'isHeadquarters' => false, 'activeStatus' => true),
        ), 200);
    }

    /**
     * 4. Sécurité renforcée OWASP & CORS Headless
     */
    public function apply_security_and_cors() {
        remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
        add_filter('rest_pre_serve_request', function ($value) {
            $origin = get_http_origin();
            $frontend_url = untrailingslashit(get_option('midh_frontend_url', 'http://localhost:3000'));
            $allowed_origins = array_filter(array_unique(array(
                $frontend_url,
                'https://midh-ci.org',
                'https://www.midh-ci.org',
            )));

            // Autoriser localhost uniquement en environnement de développement local
            $site_host = wp_parse_url(home_url(), PHP_URL_HOST);
            if ($site_host && (substr($site_host, -6) === '.local' || $site_host === 'localhost' || $site_host === '127.0.0.1')) {
                $allowed_origins[] = 'http://localhost:3000';
            }

            if ($origin && in_array(untrailingslashit($origin), $allowed_origins, true)) {
                header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
                header('Vary: Origin');
                header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
                header('Access-Control-Allow-Credentials: true');
                header('Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, X-MIDH-Key');
            }

            // Forcer l'absence de cache sur toutes les réponses de l'API REST pour garantir la synchronisation instantanée avec Next.js
            header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            return $value;
        });

        // Bloquer l'énumération des utilisateurs WordPress pour les requêtes anonymes
        add_filter('rest_endpoints', function ($endpoints) {
            if (!is_user_logged_in() && isset($endpoints['/wp/v2/users'])) {
                unset($endpoints['/wp/v2/users']);
            }
            if (!is_user_logged_in() && isset($endpoints['/wp/v2/users/(?P<id>[\d]+)'])) {
                unset($endpoints['/wp/v2/users/(?P<id>[\d]+)']);
            }
            return $endpoints;
        });
    }

    public function harden_wordpress_security() {
        // Supprimer la divulgation de version WordPress
        remove_action('wp_head', 'wp_generator');
        add_filter('the_generator', '__return_empty_string');

        // Désactiver XML-RPC
        add_filter('xmlrpc_enabled', '__return_false');
    }

    /**
     * 5. Configuration des rôles : Éditeur MIDH + Capacité d'upload pour Contributeur (sans publication)
     */
    public function setup_midh_roles() {
        add_role('midh_editor', __('Éditeur MIDH', 'midh-headless'), array(
            'read'                   => true,
            'edit_posts'             => true,
            'edit_others_posts'      => true,
            'publish_posts'          => true,
            'upload_files'           => true,
            'edit_published_posts'   => true,
            'delete_posts'           => false,
            'manage_categories'      => true,
        ));

        // Permettre au Contributeur d'illustrer ses propositions (upload_files) tout en gardant publish_posts = false
        $contributor = get_role('contributor');
        if ($contributor && !$contributor->has_cap('upload_files')) {
            $contributor->add_cap('upload_files');
        }
    }

    /**
     * Détermine le profil métier simplifié de l'utilisateur connecté
     * Retourne : 'admin' | 'editor' | 'author' | 'contributor'
     */
    public function get_midh_user_profile() {
        if (current_user_can('manage_options')) {
            return 'admin';
        }
        if (current_user_can('edit_others_posts')) {
            return 'editor';
        }
        if (current_user_can('publish_posts')) {
            return 'author';
        }
        return 'contributor';
    }

    /**
     * Vérifie si le mode Anti-Publicités est actif pour l'utilisateur courant
     * (Toujours actif pour les non-administrateurs ; activable/désactivable par l'Administrateur)
     */
    public function is_admin_ads_hidden() {
        if (!current_user_can('manage_options')) {
            return true;
        }
        return get_option('midh_hide_admin_ads', '1') === '1';
    }

    /**
     * Ajoute des classes CSS utiles sur <body> pour le thème SaaS, le rôle et le mode Anti-Pub
     */
    public function add_midh_workspace_body_classes($classes) {
        $profile = $this->get_midh_user_profile();
        $classes .= ' midh-workspace midh-role-' . sanitize_html_class($profile);
        if ($this->is_admin_ads_hidden()) {
            $classes .= ' midh-ads-hidden';
        }
        return $classes;
    }

    /**
     * Injecte le favicon et l'icône d'application officiels du MIDH (remplace le logo WordPress)
     */
    public function inject_midh_admin_favicon() {
        $frontend_url = rtrim(get_option('midh_frontend_url', 'https://www.midh-ci.org'), '/');
        if (empty($frontend_url) || strpos($frontend_url, 'localhost') !== false) {
            $frontend_url = 'https://www.midh-ci.org';
        }
        $icon_url  = esc_url($frontend_url . '/icon.png');
        $apple_url = esc_url($frontend_url . '/apple-icon.png');
        ?>
        <link rel="icon" type="image/png" sizes="32x32" href="<?php echo $icon_url; ?>" />
        <link rel="icon" type="image/png" sizes="192x192" href="<?php echo $icon_url; ?>" />
        <link rel="apple-touch-icon" href="<?php echo $apple_url; ?>" />
        <meta name="theme-color" content="#0F172A" />
        <script>
        (function() {
            var iconHref = <?php echo wp_json_encode($icon_url); ?>;
            document.addEventListener('DOMContentLoaded', function() {
                document.querySelectorAll('link[rel*="icon"]').forEach(function(el) {
                    if (el.getAttribute('href') !== iconHref) {
                        el.setAttribute('href', iconHref);
                    }
                });
            });
        })();
        </script>
        <?php
    }

    /**
     * Supprime les bannières publicitaires / promo de plugins tiers lorsque Anti-Pub est activé,
     * tout en préservant les notices MIDH et les vraies confirmations WordPress.
     */
    public function suppress_third_party_admin_ads() {
        if (!$this->is_admin_ads_hidden()) {
            return;
        }
        global $wp_filter;
        $notice_hooks = array('admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices');
        foreach ($notice_hooks as $hook_name) {
            if (empty($wp_filter[$hook_name]) || !isset($wp_filter[$hook_name]->callbacks)) {
                continue;
            }
            foreach ($wp_filter[$hook_name]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $id => $cb) {
                    // Conserver nos propres bannières MIDH (Newsroom, Galerie, etc.)
                    if (is_array($cb['function']) && isset($cb['function'][0]) && $cb['function'][0] instanceof self) {
                        continue;
                    }
                    // Conserver les notices natives core WordPress (settings_errors, update_nag géré en CSS)
                    if (is_string($cb['function']) && in_array($cb['function'], array('settings_errors', '_admin_notice_post_locked'), true)) {
                        continue;
                    }
                    // Supprimer les autres bannières promotionnelles (Yoast, LWS, Site Kit, etc.)
                    remove_action($hook_name, $cb['function'], $priority);
                }
            }
        }
    }

    /**
     * Masque les métaboxes promotionnelles (Yoast SEO) pour les rôles Contributeur & Auteur
     */
    public function hide_promo_metaboxes_for_non_admins() {
        $profile = $this->get_midh_user_profile();
        if (in_array($profile, array('contributor', 'author'), true)) {
            $post_types = array('post', 'midh_project', 'midh_document', 'midh_gallery', 'midh_slide', 'midh_partner');
            foreach ($post_types as $pt) {
                remove_meta_box('wpseo_meta', $pt, 'normal');
            }
        }
    }

    /**
     * Bascule rapide 1-clic du mode Anti-Publicités (Administrateur uniquement)
     */
    public function handle_toggle_admin_ads() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Action réservée aux administrateurs.', 'midh-headless'), 403);
        }
        check_admin_referer('midh_toggle_ads_nonce');

        $current = get_option('midh_hide_admin_ads', '1');
        $next    = ($current === '1') ? '0' : '1';
        update_option('midh_hide_admin_ads', $next);

        $redirect = wp_get_referer();
        if (!$redirect) {
            $redirect = admin_url('index.php');
        }
        $redirect = add_query_arg('midh_ads_toggled', $next, remove_query_arg('midh_ads_toggled', $redirect));
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Workflow obligatoire : tout contenu créé/soumis par un Contributeur (sans publish_posts)
     * passe automatiquement en statut 'pending' (En attente de validation) s'il tente de publier.
     */
    public function enforce_contributor_pending_workflow($data, $postarr) {
        if (!is_user_logged_in() || current_user_can('publish_posts')) {
            return $data;
        }
        $controlled_types = array('post', 'midh_project', 'midh_document', 'midh_gallery', 'midh_slide', 'midh_partner');
        if (isset($data['post_type']) && in_array($data['post_type'], $controlled_types, true)) {
            if (isset($data['post_status']) && $data['post_status'] === 'publish') {
                $data['post_status'] = 'pending';
            }
        }
        return $data;
    }

    /**
     * Filtre les menus latéraux selon le poste / rôle de l'utilisateur
     */
    public function filter_menus_by_role() {
        $profile = $this->get_midh_user_profile();

        // L'administrateur garde tous ses menus techniques
        if ($profile === 'admin') {
            return;
        }

        // Menus techniques toujours masqués pour tous les non-administrateurs
        $always_hidden = array(
            'midh-headless-settings',
            'midh-ai',
            'edit.php?post_type=page',
            'edit-comments.php',
            'themes.php',
            'plugins.php',
            'users.php',
            'tools.php',
            'options-general.php',
            'wpseo_dashboard',
            'wpseo_workouts',
            'googlesitekit-dashboard',
            'lws-cleaner',
            'lws-optimize',
            'lws-tools',
            'lws_optimize',
            'lws_cleaner',
            'lws_tools',
            'edit.php?post_type=midh_donation', // Finances strictement réservées à l'Administrateur
        );

        foreach ($always_hidden as $slug) {
            remove_menu_page($slug);
        }

        // Retirer aussi dynamiquement tout menu LWS / Yoast / Site Kit dont le slug varierait
        global $menu;
        if (is_array($menu)) {
            foreach ($menu as $item) {
                $menu_slug = isset($item[2]) ? (string) $item[2] : '';
                if (
                    stripos($menu_slug, 'lws') !== false ||
                    stripos($menu_slug, 'wpseo') !== false ||
                    stripos($menu_slug, 'googlesitekit') !== false
                ) {
                    remove_menu_page($menu_slug);
                }
            }
        }

        // Restrictions supplémentaires pour l'Auteur
        if ($profile === 'author') {
            $author_hidden = array(
                'edit.php?post_type=midh_slide',
                'edit.php?post_type=midh_document',
                'edit.php?post_type=midh_team',
                'edit.php?post_type=midh_partner',
                'edit.php?post_type=midh_subscriber',
                'edit.php?post_type=midh_volunteer',
            );
            foreach ($author_hidden as $slug) {
                remove_menu_page($slug);
            }
        }

        // Restrictions supplémentaires pour le Contributeur (il peut proposer tous les contenus publics du site,
        // mais n'accède pas aux données RH/sensibles ni aux réglages techniques)
        if ($profile === 'contributor') {
            $contributor_hidden = array(
                'edit.php?post_type=midh_team',
                'edit.php?post_type=midh_subscriber',
                'edit.php?post_type=midh_volunteer',
            );
            foreach ($contributor_hidden as $slug) {
                remove_menu_page($slug);
            }
        }
    }

    /**
     * Contrôle d'accès RBAC strict côté serveur : bloque tout accès direct par URL aux écrans interdits
     */
    public function block_unauthorized_admin_screens($screen) {
        if (!is_admin() || wp_doing_ajax() || !$screen) {
            return;
        }
        $profile = $this->get_midh_user_profile();
        if ($profile === 'admin') {
            return;
        }

        $post_type = isset($screen->post_type) ? (string) $screen->post_type : '';
        $screen_id = isset($screen->id) ? (string) $screen->id : '';
        $base      = isset($screen->base) ? (string) $screen->base : '';

        // Écrans toujours interdits aux non-administrateurs
        $forbidden_post_types = array('midh_donation', 'page');
        $forbidden_bases      = array('plugins', 'themes', 'users', 'tools', 'options-general', 'edit-comments');

        if ($profile === 'author') {
            $forbidden_post_types = array_merge($forbidden_post_types, array('midh_slide', 'midh_document', 'midh_team', 'midh_partner', 'midh_subscriber', 'midh_volunteer'));
        } elseif ($profile === 'contributor') {
            $forbidden_post_types = array_merge($forbidden_post_types, array('midh_team', 'midh_subscriber', 'midh_volunteer'));
        }

        $is_blocked_plugin_screen = (
            stripos($screen_id, 'midh-headless') !== false ||
            stripos($screen_id, 'midh-workspace') !== false ||
            stripos($screen_id, 'midh-ai') !== false ||
            stripos($screen_id, 'lws') !== false ||
            stripos($screen_id, 'wpseo') !== false ||
            stripos($screen_id, 'googlesitekit') !== false
        );

        if (
            in_array($post_type, $forbidden_post_types, true) ||
            in_array($base, $forbidden_bases, true) ||
            $is_blocked_plugin_screen
        ) {
            wp_safe_redirect(admin_url('index.php?midh_restricted=1'));
            exit;
        }
    }

    /**
     * 6. Webhook de revalidation Next.js
     */
    public function trigger_nextjs_revalidation($post_id, $post, $update) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        // Ne déclencher que pour les statuts publics
        if (!in_array($post->post_status, array('publish', 'trash'), true)) {
            return;
        }

        $frontend_url = get_option('midh_frontend_url', 'https://www.midh-ci.org');
        if (empty($frontend_url)) {
            $frontend_url = 'https://www.midh-ci.org';
        }

        $secret_token = get_option('midh_revalidate_token', 'midh_revalidate_secret_2026');
        if (empty($secret_token)) {
            $secret_token = 'midh_revalidate_secret_2026';
        }

        $clean_url = rtrim($frontend_url, '/') . '/api/revalidate?secret=' . urlencode($secret_token);

        $target_path = '/';
        if ($post->post_type === 'post') {
            $target_path = '/actualites';
        } elseif ($post->post_type === 'midh_action') {
            $target_path = '/nos-actions';
        } elseif ($post->post_type === 'midh_document') {
            $target_path = '/documents-rapports';
        } elseif ($post->post_type === 'midh_gallery') {
            $target_path = '/galerie';
        } elseif ($post->post_type === 'midh_team_member') {
            $target_path = '/a-propos';
        }

        wp_remote_post($clean_url, array(
            'blocking' => false,
            'timeout'  => 5,
            'headers'  => array('Content-Type' => 'application/json'),
            'body'     => wp_json_encode(array(
                'tag'       => 'wordpress',
                'path'      => $target_path,
                'post_id'   => $post_id,
                'post_type' => $post->post_type,
                'slug'      => $post->post_name,
            )),
        ));
    }

    public function trigger_nextjs_settings_revalidation($option, $old_value, $value) {
        if (strpos($option, 'midh_') === 0) {
            $frontend_url = get_option('midh_frontend_url', 'https://www.midh-ci.org');
            if (empty($frontend_url)) {
                $frontend_url = 'https://www.midh-ci.org';
            }

            $secret_token = get_option('midh_revalidate_token', 'midh_revalidate_secret_2026');
            if (empty($secret_token)) {
                $secret_token = 'midh_revalidate_secret_2026';
            }

            $clean_url = rtrim($frontend_url, '/') . '/api/revalidate?secret=' . urlencode($secret_token);

            wp_remote_post($clean_url, array(
                'blocking' => false,
                'timeout'  => 5,
                'headers'  => array('Content-Type' => 'application/json'),
                'body'     => wp_json_encode(array(
                    'tag'  => 'wordpress',
                    'path' => '/a-propos',
                )),
            ));
        }
    }

    /**
     * 7. Page d'options dans le tableau de bord WordPress
     */
    public function register_admin_menu() {
        add_menu_page(
            __('Réglages MIDH Headless', 'midh-headless'),
            __('MIDH Headless', 'midh-headless'),
            'manage_options',
            'midh-headless-settings',
            array($this, 'render_admin_settings_page'),
            'dashicons-shield',
            25
        );

        add_submenu_page(
            'midh-headless-settings',
            __('Anti-Pub & Espace de Travail MIDH', 'midh-headless'),
            __('🛡️ Anti-Pub & Rôles', 'midh-headless'),
            'manage_options',
            'midh-workspace-control',
            array($this, 'render_workspace_control_page')
        );
    }

    /**
     * Page dédiée (Administrateur) : Activation/Désactivation des publicités & Matrice des rôles
     */
    public function render_workspace_control_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Accès réservé aux administrateurs.', 'midh-headless'));
        }

        if (isset($_POST['midh_save_workspace_control']) && check_admin_referer('midh_workspace_control_action', 'midh_workspace_control_nonce')) {
            $hide_ads = isset($_POST['midh_hide_admin_ads']) ? '1' : '0';
            update_option('midh_hide_admin_ads', $hide_ads);
            echo '<div class="notice notice-success is-dismissible" style="display:block !important;"><p><strong>✅ Préférences MIDH Workspace enregistrées avec succès.</strong></p></div>';
        }

        $hide_ads = get_option('midh_hide_admin_ads', '1') === '1';
        ?>
        <div class="wrap" style="max-width: 980px;">
            <div style="background: linear-gradient(135deg, #0F172A 0%, #064E3B 100%); color: #ffffff; padding: 28px 32px; border-radius: 16px; margin: 16px 0 24px 0; box-shadow: 0 12px 30px rgba(15,23,42,0.12);">
                <div style="display:inline-flex; align-items:center; gap:8px; padding:4px 12px; border-radius:999px; background:rgba(16,185,129,0.2); border:1px solid rgba(52,211,153,0.4); font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; color:#A7F3D0; margin-bottom:10px;">
                    🛡️ Contrôle Administrateur · MIDH Workspace
                </div>
                <h1 style="color:#ffffff !important; margin:0 0 6px 0; font-size:24px;">Mode Bureau Propre (Anti-Publicités) &amp; Gouvernance des Comptes</h1>
                <p style="margin:0; color:#CBD5E1; font-size:14px;">Masquez les bannières promotionnelles des extensions tierces (LWS, Yoast, Site Kit) et visualisez les droits automatiques de chaque rôle.</p>
            </div>

            <form method="post" style="background:#ffffff; border:1px solid #E2E8F0; border-radius:16px; padding:24px 28px; margin-bottom:24px; box-shadow:0 4px 16px rgba(15,23,42,0.04);">
                <?php wp_nonce_field('midh_workspace_control_action', 'midh_workspace_control_nonce'); ?>
                <div style="display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap;">
                    <div style="max-width:660px;">
                        <h2 style="margin:0 0 6px 0; font-size:18px; color:#0F172A;">🛡️ Masquer les publicités &amp; bannières parasites dans le tableau de bord</h2>
                        <p style="margin:0; color:#475569; font-size:13px; line-height:1.6;">
                            Lorsque cette option est activée, toutes les bannières promo (Yoast Premium, LWS Optimize/Cleaner, Site Kit, notifications commerciales) sont masquées pour vous offrir une interface légère, tout en conservant les vraies confirmations d'enregistrement et les erreurs critiques. <em>(Pour les Éditeurs, Auteurs et Contributeurs, le mode propre reste toujours activé automatiquement.)</em>
                        </p>
                    </div>
                    <label style="display:inline-flex; align-items:center; gap:10px; background:<?php echo $hide_ads ? '#ECFDF5' : '#FEF2F2'; ?>; border:1px solid <?php echo $hide_ads ? '#A7F3D0' : '#FECACA'; ?>; padding:12px 18px; border-radius:12px; cursor:pointer; font-weight:700; color:<?php echo $hide_ads ? '#065F46' : '#991B1B'; ?>;">
                        <input type="checkbox" name="midh_hide_admin_ads" value="1" <?php checked($hide_ads, true); ?> style="width:18px; height:18px; margin:0;" />
                        <span><?php echo $hide_ads ? 'Anti-Pub ACTIF' : 'Publicités visibles'; ?></span>
                    </label>
                </div>
                <div style="margin-top:20px; padding-top:16px; border-top:1px solid #F1F5F9;">
                    <button type="submit" name="midh_save_workspace_control" class="button button-primary" style="padding:8px 20px; height:auto;">Enregistrer le réglage Anti-Pub</button>
                </div>
            </form>

            <div style="background:#ffffff; border:1px solid #E2E8F0; border-radius:16px; padding:24px 28px; box-shadow:0 4px 16px rgba(15,23,42,0.04);">
                <h2 style="margin:0 0 14px 0; font-size:18px; color:#0F172A;">👥 Matrice active des rôles &amp; tableaux de bord</h2>
                <table class="widefat striped" style="border-radius:10px; overflow:hidden; border:1px solid #E2E8F0;">
                    <thead>
                        <tr>
                            <th>Rôle WordPress</th>
                            <th>Tableau de bord affiché</th>
                            <th>Droits d'édition &amp; publication</th>
                            <th>Sections techniques / Finances</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Administrateur</strong></td>
                            <td>Vue complète + Statut API &amp; Anti-Pub</td>
                            <td>Tous droits (création, validation, publication, suppression)</td>
                            <td>✅ Accès complet (Dons, MIDH Headless, MIDH AI, Extensions, Comptes)</td>
                        </tr>
                        <tr>
                            <td><strong>Éditeur / Éditeur MIDH</strong></td>
                            <td>Pôle Édition &amp; Secrétariat + File de validation</td>
                            <td>Articles, Projets, Documents, Galerie, Slides, Partenaires, Équipe, Bénévolat, Newsletter (peut valider &amp; publier)</td>
                            <td>🔒 Bloqué (Dons, réglages API/IA, Extensions, LWS, Yoast, Comptes)</td>
                        </tr>
                        <tr>
                            <td><strong>Auteur</strong></td>
                            <td>Espace Rédacteur</td>
                            <td>Ses Articles, Projets, Galerie &amp; Médias (peut publier ses propres contenus)</td>
                            <td>🔒 Bloqué</td>
                        </tr>
                        <tr>
                            <td><strong>Contributeur</strong></td>
                            <td>Espace Contribution + Suivi de mes soumissions</td>
                            <td>Peut proposer &amp; illustrer Articles, Projets, Documents, Galerie, Slides, Partenaires → <strong>soumis à validation obligatoire</strong> (jamais publié directement)</td>
                            <td>🔒 Bloqué (ne voit ni Équipe, ni Bénévoles, ni Newsletter, ni Dons, ni Technique)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function register_settings() {
        register_setting('midh_settings_group', 'midh_org_name');
        register_setting('midh_settings_group', 'midh_creation_date');
        register_setting('midh_settings_group', 'midh_members_count');
        register_setting('midh_settings_group', 'midh_sections_count');
        register_setting('midh_settings_group', 'midh_address');
        register_setting('midh_settings_group', 'midh_phone');
        register_setting('midh_settings_group', 'midh_whatsapp');
        register_setting('midh_settings_group', 'midh_email');
        register_setting('midh_settings_group', 'midh_frontend_url');
        register_setting('midh_settings_group', 'midh_revalidate_token');
        register_setting('midh_settings_group', 'midh_bridge_secret');

        // Réglages des textes institutionnels (Page À propos & Présentation)
        register_setting('midh_settings_group', 'midh_about_hero_tag');
        register_setting('midh_settings_group', 'midh_about_hero_title');
        register_setting('midh_settings_group', 'midh_about_hero_subtitle');
        register_setting('midh_settings_group', 'midh_about_history_p1');
        register_setting('midh_settings_group', 'midh_about_history_p2');
        register_setting('midh_settings_group', 'midh_about_mission');
        register_setting('midh_settings_group', 'midh_about_vision');
        register_setting('midh_settings_group', 'midh_about_values');
        register_setting('midh_settings_group', 'midh_about_team_photo');

        // Réglages du Mot du Président (Conditionnel à la saisie)
        register_setting('midh_settings_group', 'midh_president_title');
        register_setting('midh_settings_group', 'midh_president_badge');
        register_setting('midh_settings_group', 'midh_president_quote');
        register_setting('midh_settings_group', 'midh_president_content');
        register_setting('midh_settings_group', 'midh_president_name');
        register_setting('midh_settings_group', 'midh_president_role');
        register_setting('midh_settings_group', 'midh_president_subrole');
        register_setting('midh_settings_group', 'midh_president_photo');
        register_setting('midh_settings_group', 'midh_president_image_position');
        register_setting('midh_settings_group', 'midh_president_signature_note');
        register_setting('midh_settings_group', 'midh_hide_admin_ads');
    }

    public function render_admin_settings_page() {
        if (isset($_POST['midh_run_manual_repair']) && check_admin_referer('midh_repair_action', 'midh_repair_nonce')) {
            $repair_res = $this->execute_repair_and_sync();
            ?>
            <div class="notice notice-success is-dismissible" style="display:block !important; padding:15px; margin:20px 0; border-left:4px solid #005a36;">
                <h3 style="margin:0 0 10px 0; color:#005a36;">✅ Réparation & Synchronisation MIDH exécutée avec succès !</h3>
                <ul style="list-style:disc; margin-left:25px;">
                    <li>Remplacements d'URLs locales : <strong><?php echo intval($repair_res['url_replacements']); ?></strong></li>
                    <li>Fichiers médias enregistrés : <strong><?php echo intval($repair_res['attachments_created']); ?></strong></li>
                    <li>Carrousels & Slides reliés : <strong><?php echo intval($repair_res['slides_linked']); ?></strong></li>
                    <li>Projets reliés : <strong><?php echo intval($repair_res['projects_linked']); ?></strong></li>
                    <li>Documents PDF réparés : <strong><?php echo intval($repair_res['documents_fixed']); ?></strong></li>
                </ul>
            </div>
            <?php
        }
        ?>
        <div class="wrap" style="max-width: 900px;">
            <h1><span class="dashicons dashicons-shield" style="font-size: 32px; width: 32px; height: 32px; vertical-align: middle;"></span> <?php _e('Configuration MIDH Headless & Synchronisation Next.js', 'midh-headless'); ?></h1>
            <p><?php _e('Gérez les coordonnées officielles, les textes institutionnels et la liaison technique avec le frontend Next.js déployé sur Vercel.', 'midh-headless'); ?></p>

            <div class="midh-bridge-box" style="background:#fff; border:1px solid #c3c4c7; border-left:4px solid #005a36; padding:20px; border-radius:8px; margin:20px 0; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top:0; color:#005a36; display:flex; align-items:center; gap:8px;">
                    <span class="dashicons dashicons-admin-links" style="font-size:24px;"></span>
                    <?php _e('Pont Direct Antigravity & Réparation Automatique des Médias', 'midh-headless'); ?>
                </h2>
                <p><?php _e('Cliquez sur le bouton ci-dessous pour relier immédiatement tous les fichiers images et rapports PDF envoyés sur le serveur (dossier uploads) avec les carrousels, projets et documents du site Next.js.', 'midh-headless'); ?></p>
                <form method="post" style="display:inline-block; margin-right:15px;">
                    <?php wp_nonce_field('midh_repair_action', 'midh_repair_nonce'); ?>
                    <button type="submit" name="midh_run_manual_repair" value="1" class="button button-primary button-hero" style="background:#005a36; border-color:#004026; color:#fff; text-shadow:none;">
                        ⚡ <?php _e('Réparer & Lier Tous les Médias Maintenant', 'midh-headless'); ?>
                    </button>
                </form>
                <span class="description" style="display:inline-block; vertical-align:middle;">
                    <?php _e('Utilisez le bouton ci-dessus ou appelez l\'API REST avec l\'en-tête sécurisé X-MIDH-Key.', 'midh-headless'); ?>
                </span>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('midh_settings_group'); ?>
                
                <h2 class="title"><?php _e('Liaison Frontend Next.js (Vercel)', 'midh-headless'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('URL du Frontend Next.js', 'midh-headless'); ?></th>
                        <td>
                            <input type="url" name="midh_frontend_url" value="<?php echo esc_attr(get_option('midh_frontend_url', 'http://localhost:3000')); ?>" class="regular-text" placeholder="https://midh-ci.org ou https://mon-site.vercel.app" />
                            <p class="description"><?php _e('URL publique du frontend pour le CORS et les webhooks.', 'midh-headless'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Jeton Secret de Revalidation', 'midh-headless'); ?></th>
                        <td>
                            <input type="password" autocomplete="new-password" name="midh_revalidate_token" value="<?php echo esc_attr(get_option('midh_revalidate_token', '')); ?>" class="regular-text" placeholder="Ex. jeton_aléatoire_complexe" />
                            <p class="description"><?php _e('Doit correspondre à la variable d\'environnement REVALIDATE_SECRET_TOKEN du frontend.', 'midh-headless'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Clé Secrète API Bridge (X-MIDH-Key)', 'midh-headless'); ?></th>
                        <td>
                            <input type="password" autocomplete="new-password" name="midh_bridge_secret" value="<?php echo esc_attr($this->get_bridge_secret()); ?>" class="regular-text" />
                            <p class="description"><?php _e('Clé générée aléatoirement pour authentifier les appels REST serveur-à-serveur (en-tête X-MIDH-Key / MIDH_WP_BRIDGE_SECRET).', 'midh-headless'); ?></p>
                        </td>
                    </tr>
                </table>

                <h2 class="title"><?php _e('Coordonnées & Informations Officielles', 'midh-headless'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Nom de l\'organisation', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_org_name" value="<?php echo esc_attr(get_option('midh_org_name', 'Mouvement Ivoirien des Droits Humains (MIDH)')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Date de création', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_creation_date" value="<?php echo esc_attr(get_option('midh_creation_date', '08 octobre 2000')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Nombre de membres', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_members_count" value="<?php echo esc_attr(get_option('midh_members_count', '300+')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Nombre de sections', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_sections_count" value="<?php echo esc_attr(get_option('midh_sections_count', 'Environ 20')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Adresse physique du siège', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_address" value="<?php echo esc_attr(get_option('midh_address', 'Abidjan, Cocody Angré, Carrefour les Oscars')); ?>" class="large-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Téléphone officiel', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_phone" value="<?php echo esc_attr(get_option('midh_phone', '+225 01 01 49 87 39')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Ligne WhatsApp', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_whatsapp" value="<?php echo esc_attr(get_option('midh_whatsapp', '+225 01 01 49 87 39')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Email officiel', 'midh-headless'); ?></th>
                        <td><input type="email" name="midh_email" value="<?php echo esc_attr(get_option('midh_email', 'info@midh-ci.org')); ?>" class="regular-text" /></td>
                    </tr>
                </table>

                <h2 class="title" style="margin-top: 30px;"><span class="dashicons dashicons-id-alt" style="font-size: 24px; vertical-align: middle; margin-right: 4px;"></span> <?php _e('Présentation Institutionnelle & Page « À Propos »', 'midh-headless'); ?></h2>
                <p class="description"><?php _e('Modifiez librement les textes officiels de la page À propos. Vos modifications sont transmises en temps réel à Next.js.', 'midh-headless'); ?></p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Surtitre d\'en-tête (Tag)', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_about_hero_tag" value="<?php echo esc_attr(get_option('midh_about_hero_tag', 'Présentation Institutionnelle')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Titre principal d\'accroche', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_about_hero_title" value="<?php echo esc_attr(get_option('midh_about_hero_title', 'Fidèle aux valeurs de justice et de dignité depuis 2000.')); ?>" class="large-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Sous-titre introductif', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_hero_subtitle" rows="3" class="large-text"><?php echo esc_textarea(get_option('midh_about_hero_subtitle', 'Le Mouvement Ivoirien des Droits Humains (MIDH) est une organisation non gouvernementale laïque, indépendante et à but non lucratif, régie par la loi ivoirienne.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Notre Histoire (Paragraphe 1)', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_history_p1" rows="4" class="large-text"><?php echo esc_textarea(get_option('midh_about_history_p1', 'Le Mouvement Ivoirien des Droits Humains (MIDH) a été fondé le 8 octobre 2000 en Côte d\'Ivoire par un collectif de juristes, d\'universitaires, de syndicalistes et de citoyens engagés, face aux défis majeurs de protection des libertés fondamentales et aux crises sociopolitiques de l\'époque.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Notre Histoire (Paragraphe 2)', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_history_p2" rows="4" class="large-text"><?php echo esc_textarea(get_option('midh_about_history_p2', 'Dès sa création, le MIDH s\'est distingué par sa rigueur documentaire, son impartialité et son courage civique. L\'organisation a constamment maintenu une présence active de veille, d\'assistance judiciaire aux victimes et d\'interpellation des pouvoirs publics, sans jamais transiger sur son indépendance politique ou confessionnelle.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Notre Mission', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_mission" rows="3" class="large-text"><?php echo esc_textarea(get_option('midh_about_mission', 'Assurer la promotion, la protection et la défense des droits de l\'Homme reconnus, et œuvrer pour l\'effectivité des droits économiques, sociaux et culturels de chaque citoyen en Côte d\'Ivoire.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Notre Vision', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_vision" rows="3" class="large-text"><?php echo esc_textarea(get_option('midh_about_vision', 'Une société ivoirienne démocratique, équitable et pacifiée, où la dignité inhérente à toute personne humaine est garantie et protégée par un État de droit exemplaire.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Nos Valeurs', 'midh-headless'); ?></th>
                        <td><textarea name="midh_about_values" rows="3" class="large-text"><?php echo esc_textarea(get_option('midh_about_values', 'Indépendance, intégrité, solidarité, non-discrimination, vérité factuelle et engagement désintéressé au service des populations les plus vulnérables.')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Photo de groupe de toute l\'équipe', 'midh-headless'); ?></th>
                        <td>
                            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 8px;">
                                <input type="text" id="midh_about_team_photo" name="midh_about_team_photo" value="<?php echo esc_attr(get_option('midh_about_team_photo', '/images/midh-team-group.jpg')); ?>" class="large-text" placeholder="https://... ou /images/midh-team-group.jpg" style="flex: 1;" />
                                <button type="button" id="midh_upload_team_photo_btn" class="button button-secondary" style="white-space: nowrap;">📷 <?php _e('Choisir dans la médiathèque', 'midh-headless'); ?></button>
                            </div>
                            <p class="description"><?php _e('Sélectionnez ou collez l\'URL de la photo panoramique de groupe (Assemblée générale, membres et équipe) affichée en haut de la page À propos.', 'midh-headless'); ?></p>
                        </td>
                    </tr>
                </table>

                <h2 style="margin-top: 35px; padding-bottom: 10px; border-bottom: 2px solid #005a36; color: #005a36;">
                    ✍️ <?php _e('Le Mot du Président (Optionnel - Affiché sur le site uniquement si rempli)', 'midh-headless'); ?>
                </h2>
                <p class="description" style="margin-bottom: 20px;">
                    <?php _e('Laissez ces champs vides si vous ne souhaitez pas encore afficher la section sur le site. Dès que vous remplirez le message ou la citation, le bloc apparaîtra automatiquement sur la page À propos entre la photo de groupe et Notre Histoire.', 'midh-headless'); ?>
                </p>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php _e('Titre de la section', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_title" value="<?php echo esc_attr(get_option('midh_president_title', '')); ?>" placeholder="Ex: Le Mot du Président" class="large-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Badge d\'accroche', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_badge" value="<?php echo esc_attr(get_option('midh_president_badge', 'Message Institutionnel')); ?>" placeholder="Ex: Message Institutionnel" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Citation forte en exergue', 'midh-headless'); ?></th>
                        <td><textarea name="midh_president_quote" rows="3" class="large-text" placeholder="Phrase d'accroche marquante du Président..."><?php echo esc_textarea(get_option('midh_president_quote', '')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Texte / Discours du Président', 'midh-headless'); ?></th>
                        <td><textarea name="midh_president_content" rows="6" class="large-text" placeholder="Rédigez ici le mot ou discours officiel du Président..."><?php echo esc_textarea(get_option('midh_president_content', '')); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Nom & Prénoms du Président', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_name" value="<?php echo esc_attr(get_option('midh_president_name', 'Me COULIBALY Brahima')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Titre & Rôle officiel', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_role" value="<?php echo esc_attr(get_option('midh_president_role', "Président du Conseil d'Administration")); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Fonction juridique / Qualification', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_subrole" value="<?php echo esc_attr(get_option('midh_president_subrole', 'Avocat au Barreau')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Position du portrait photo', 'midh-headless'); ?></th>
                        <td>
                            <?php $pos = get_option('midh_president_image_position', 'left'); ?>
                            <select name="midh_president_image_position">
                                <option value="left" <?php selected($pos, 'left'); ?>><?php _e('Photo à Gauche, Texte à Droite', 'midh-headless'); ?></option>
                                <option value="right" <?php selected($pos, 'right'); ?>><?php _e('Photo à Droite, Texte à Gauche', 'midh-headless'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Photo officielle du Président', 'midh-headless'); ?></th>
                        <td>
                            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 8px;">
                                <input type="text" id="midh_president_photo" name="midh_president_photo" value="<?php echo esc_attr(get_option('midh_president_photo', '')); ?>" class="large-text" placeholder="https://..." style="flex: 1;" />
                                <button type="button" id="midh_upload_president_photo_btn" class="button button-secondary" style="white-space: nowrap;">📷 <?php _e('Choisir dans la médiathèque', 'midh-headless'); ?></button>
                            </div>
                            <p class="description"><?php _e('Sélectionnez la photo portrait du Président depuis la médiathèque WordPress.', 'midh-headless'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Mention de bas de signature', 'midh-headless'); ?></th>
                        <td><input type="text" name="midh_president_signature_note" value="<?php echo esc_attr(get_option('midh_president_signature_note', "Mandat 2024 – Présent • Abidjan, Côte d'Ivoire")); ?>" class="large-text" /></td>
                    </tr>
                </table>

                <?php submit_button(__('Enregistrer les réglages', 'midh-headless')); ?>
            </form>

            <script>
            jQuery(document).ready(function($) {
                var teamPhotoUploader;
                $('#midh_upload_team_photo_btn').on('click', function(e) {
                    e.preventDefault();
                    if (teamPhotoUploader) {
                        teamPhotoUploader.open();
                        return;
                    }
                    teamPhotoUploader = wp.media({
                        title: 'Choisir la photo officielle de l\'équipe / Assemblée générale',
                        button: { text: 'Utiliser cette photo pour la page À propos' },
                        multiple: false,
                        library: { type: 'image' }
                    });
                    teamPhotoUploader.on('select', function() {
                        var attachment = teamPhotoUploader.state().get('selection').first().toJSON();
                        var url = attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
                        $('#midh_about_team_photo').val(url);
                    });
                    teamPhotoUploader.open();
                });

                var presidentPhotoUploader;
                $('#midh_upload_president_photo_btn').on('click', function(e) {
                    e.preventDefault();
                    if (presidentPhotoUploader) {
                        presidentPhotoUploader.open();
                        return;
                    }
                    presidentPhotoUploader = wp.media({
                        title: 'Choisir la photo officielle du Président',
                        button: { text: 'Utiliser cette photo' },
                        multiple: false,
                        library: { type: 'image' }
                    });
                    presidentPhotoUploader.on('select', function() {
                        var attachment = presidentPhotoUploader.state().get('selection').first().toJSON();
                        var url = attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
                        $('#midh_president_photo').val(url);
                    });
                    presidentPhotoUploader.open();
                });
            });
            </script>
        </div>
        <?php
    }

    /**
     * 6. PERSONNALISATION COMPLÈTE DE L'INTERFACE ADMIN (MIDH Studio)
     */
    public function enqueue_admin_theme($hook) {
        $css_path = plugin_dir_path(__FILE__) . 'assets/admin-theme.css';
        $ver = '2.2.3-' . (file_exists($css_path) ? filemtime($css_path) : '1');
        wp_enqueue_style(
            'midh-admin-theme',
            plugin_dir_url(__FILE__) . 'assets/admin-theme.css',
            array(),
            $ver
        );

        // Injection inline des styles critiques MIDH Workspace (immunisé contre le cache CSS LWS/navigateur)
        $inline_workspace_css = '
            #wpadminbar .quicklinks { display:flex !important; align-items:center !important; justify-content:space-between !important; width:100% !important; height:48px !important; }
            #wpadminbar .midh-ab-brand { display:inline-flex !important; align-items:center !important; gap:7px !important; font-weight:800 !important; color:#0f172a !important; white-space:nowrap !important; }
            #wpadminbar .midh-ab-logo { width:20px !important; height:20px !important; max-width:20px !important; max-height:20px !important; object-fit:contain !important; border-radius:4px !important; background:#fff !important; border:1px solid #e2e8f0 !important; flex-shrink:0 !important; }
            #wpadminbar #wp-admin-bar-root-default, #wpadminbar #wp-admin-bar-top-secondary { display:flex !important; align-items:center !important; flex-wrap:nowrap !important; float:none !important; position:static !important; }
            #wpadminbar #wp-admin-bar-top-secondary { margin-left:auto !important; }
            #wpadminbar #wp-admin-bar-my-account { white-space:nowrap !important; }
            #wpadminbar #wp-admin-bar-midh-dashboard-home > a { padding:0 12px !important; }
            #screen-meta-links { top:0 !important; }
            #screen-meta { margin-top:0 !important; }
            body.wp-admin select { padding:6px 32px 6px 12px !important; line-height:1.45 !important; min-height:38px !important; height:auto !important; box-sizing:border-box !important; }
            body.midh-ads-hidden .hidden, body.midh-ads-hidden #lost-connection-notice.hidden, body.midh-ads-hidden #local-storage-notice.hidden { display:none !important; }
            body.midh-workspace #adminmenuback, body.midh-workspace #adminmenuwrap, body.midh-workspace #adminmenu { background:linear-gradient(180deg,#0f172a 0%,#111827 100%) !important; }
            body.midh-workspace #adminmenu::before { content:"MIDH WORKSPACE" !important; color:#34d399 !important; }
            body.midh-workspace #adminmenu li.current > a.menu-top, body.midh-workspace #adminmenu li.wp-has-current-submenu > a.wp-has-current-submenu { background:linear-gradient(135deg,#059669 0%,#10b981 100%) !important; border-radius:10px !important; }
            body.index-php #dashboard-widgets-wrap, body.index-php #dashboard-widgets, body.index-php #dashboard-widgets .postbox-container, body.index-php #dashboard-widgets #postbox-container-1 { width:100% !important; max-width:100% !important; float:none !important; display:block !important; }
            body.index-php #dashboard-widgets .postbox-container:not(#postbox-container-1) { display:none !important; }
            #midh_dashboard_hub_widget { background:transparent !important; border:none !important; box-shadow:none !important; margin:0 !important; }
            #midh_dashboard_hub_widget .postbox-header { display:none !important; }
            #midh_dashboard_hub_widget .inside { padding:0 !important; margin:0 !important; }
            .midh-ws-wrap { display:flex; flex-direction:column; gap:20px; padding-top:4px; }
            .midh-ws-toast { display:flex; align-items:center; gap:10px; padding:12px 16px; border-radius:12px; font-size:13px; font-weight:600; }
            .midh-ws-toast-warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; }
            .midh-ws-toast-ok { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
            .midh-ws-hero { background:linear-gradient(135deg,#0f172a 0%,#134e4a 55%,#065f46 100%); color:#fff; border-radius:18px; padding:28px 32px; box-shadow:0 14px 32px -8px rgba(15,23,42,0.2); }
            .midh-ws-hero-top { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
            .midh-ws-role-chip { display:inline-flex; align-items:center; padding:4px 12px; border-radius:999px; background:rgba(52,211,153,0.16); border:1px solid rgba(52,211,153,0.4); color:#a7f3d0; font-size:11px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; }
            .midh-ws-date { font-size:12px; color:#cbd5e1; text-transform:capitalize; font-weight:500; }
            .midh-ws-hero h2 { margin:0 0 6px 0 !important; font-size:26px !important; color:#fff !important; }
            .midh-ws-hero p { margin:0 0 20px 0 !important; color:#cbd5e1 !important; font-size:14px !important; max-width:720px; line-height:1.55; }
            .midh-ws-actions { display:flex; flex-wrap:wrap; gap:10px; }
            .midh-ws-btn-primary,.midh-ws-btn-secondary,.midh-ws-btn-ghost { display:inline-flex; align-items:center; gap:6px; padding:9px 16px; border-radius:10px; font-size:13px; font-weight:700; text-decoration:none !important; }
            .midh-ws-btn-primary { background:#10b981; color:#fff !important; }
            .midh-ws-btn-secondary { background:rgba(255,255,255,0.12); color:#fff !important; border:1px solid rgba(255,255,255,0.22); }
            .midh-ws-btn-ghost { background:transparent; color:#a7f3d0 !important; border:1px solid rgba(167,243,208,0.35); }
            .midh-ws-review-bar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; padding:16px 22px; border-radius:14px; background:#fff; border:1px solid #e2e8f0; }
            .midh-ws-review-bar.has-pending { background:linear-gradient(90deg,#fffbeb 0%,#fff 65%); border-color:#fcd34d; }
            .midh-ws-review-bar.is-clear { background:linear-gradient(90deg,#ecfdf5 0%,#fff 55%); border-color:#a7f3d0; }
            .midh-ws-review-left { display:flex; align-items:center; gap:12px; }
            .midh-ws-review-links { display:flex; flex-wrap:wrap; gap:8px; }
            .midh-ws-review-links a { padding:6px 12px; border-radius:8px; background:#d97706; color:#fff !important; font-size:12px; font-weight:700; text-decoration:none !important; }
            .midh-ws-contrib-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
            .midh-ws-mini-kpi { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:16px 20px; display:flex; align-items:center; justify-content:space-between; }
            .midh-ws-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; }
            .midh-ws-card { background:#fff; border:1px solid #e2e8f0; border-top:3px solid var(--card-accent,#059669); border-radius:14px; padding:18px 20px; display:flex; flex-direction:column; justify-content:space-between; gap:12px; box-shadow:0 2px 10px rgba(15,23,42,0.03); }
            .midh-ws-card-top { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
            .midh-ws-card-title { font-size:13px; font-weight:700; color:#334155; flex:1; }
            .midh-ws-card-value { font-size:28px; font-weight:800; color:#0f172a; line-height:1.1; }
            .midh-ws-card-footer { display:flex; align-items:center; justify-content:space-between; padding-top:10px; border-top:1px solid #f1f5f9; gap:8px; }
            .midh-ws-link { font-size:12.5px; font-weight:600; color:#475569 !important; text-decoration:none !important; }
            .midh-ws-quick { padding:5px 10px; border-radius:8px; background:#f1f5f9; color:#0f172a !important; font-size:11.5px; font-weight:700; text-decoration:none !important; }
            .midh-ws-pending-pill { padding:2px 8px; border-radius:999px; background:#fef3c7; color:#92400e; border:1px solid #fde68a; font-size:11px; font-weight:700; }
            .midh-ws-info-pill { padding:2px 8px; border-radius:999px; background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; font-size:11px; font-weight:700; }
            .midh-ws-widgets-row { display:grid; grid-template-columns:1.4fr 1fr; gap:16px; }
            .midh-ws-panel { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:20px 22px; }
            .midh-ws-panel-head { display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid #f1f5f9; }
            .midh-ws-panel-head h3 { margin:0 !important; font-size:15px !important; color:#0f172a !important; }
            .midh-ws-activity-list { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:10px; }
            .midh-ws-activity-list li { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:9px 12px; border-radius:10px; background:#f8fafc; border:1px solid #f1f5f9; }
            .midh-ws-act-main { display:flex; align-items:center; gap:8px; min-width:0; }
            .midh-ws-act-type { font-size:10.5px; font-weight:700; text-transform:uppercase; padding:2px 7px; border-radius:6px; background:#e2e8f0; color:#334155; }
            .midh-ws-act-title { font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .midh-ws-act-meta { display:flex; align-items:center; gap:8px; flex-shrink:0; }
            .midh-ws-status-pill { font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; border:1px solid transparent; }
            .midh-ws-act-edit { font-size:12px; font-weight:700; color:#059669 !important; text-decoration:none !important; }
            .midh-ws-tips { display:flex; flex-direction:column; gap:12px; }
            .midh-ws-tip { padding:12px 14px; border-radius:10px; background:#f8fafc; border:1px solid #e2e8f0; }
            .midh-ws-tip strong { display:block; font-size:13px; color:#0f172a; margin-bottom:4px; }
            .midh-ws-tip p { margin:0 !important; font-size:12.5px; color:#475569; line-height:1.5; }
            @media (max-width:1180px){ .midh-ws-grid{grid-template-columns:repeat(2,minmax(0,1fr));} .midh-ws-widgets-row{grid-template-columns:1fr;} }
            @media (max-width:782px){ .midh-ws-grid,.midh-ws-contrib-summary{grid-template-columns:1fr;} }
        ';
        wp_add_inline_style('midh-admin-theme', $inline_workspace_css);

        global $post;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $current_pt = '';
        if ($screen && !empty($screen->post_type)) {
            $current_pt = $screen->post_type;
        } elseif (isset($_GET['post_type'])) {
            $current_pt = sanitize_key(wp_unslash($_GET['post_type']));
        } elseif (isset($post) && !empty($post->post_type)) {
            $current_pt = $post->post_type;
        }
        $media_post_types = array('post', 'midh_team', 'midh_slide', 'midh_document', 'midh_gallery', 'midh_partner', 'midh_project');
        if ($hook === 'toplevel_page_midh-headless-settings' || (($hook === 'post.php' || $hook === 'post-new.php') && in_array($current_pt, $media_post_types, true))) {
            wp_enqueue_media();
        }
    }

    public function enqueue_login_theme() {
        wp_enqueue_style(
            'midh-login-theme',
            plugin_dir_url(__FILE__) . 'assets/login-theme.css',
            array(),
            '1.1.0'
        );
    }

    public function custom_login_logo_url() {
        return get_option('midh_frontend_url', 'http://localhost:3000');
    }

    public function custom_login_logo_title() {
        return 'MIDH - Mouvement Ivoirien des Droits Humains';
    }

    public function customize_admin_bar($wp_admin_bar) {
        $profile = $this->get_midh_user_profile();

        // Nettoyer la barre supérieure : retirer tous les nœuds WordPress superflus ou promo
        $wp_admin_bar->remove_node('wp-logo');
        $wp_admin_bar->remove_node('updates');
        $wp_admin_bar->remove_node('comments');
        $wp_admin_bar->remove_node('new-content');
        $wp_admin_bar->remove_node('search');
        $wp_admin_bar->remove_node('site-name');

        if ($profile !== 'admin' || $this->is_admin_ads_hidden()) {
            $all_nodes = $wp_admin_bar->get_nodes();
            if (is_array($all_nodes)) {
                foreach ($all_nodes as $node_id => $node_obj) {
                    if (
                        stripos((string) $node_id, 'lws') !== false ||
                        stripos((string) $node_id, 'wpseo') !== false ||
                        stripos((string) $node_id, 'googlesitekit') !== false
                    ) {
                        $wp_admin_bar->remove_node($node_id);
                    }
                }
            }
        }

        $frontend_url = rtrim(get_option('midh_frontend_url', 'https://www.midh-ci.org'), '/');
        if (empty($frontend_url) || strpos($frontend_url, 'localhost') !== false) {
            $frontend_url = 'https://www.midh-ci.org';
        }
        $icon_url = esc_url($frontend_url . '/icon.png');

        // Bouton App Logo : MIDH Workspace (dimensions strictes en HTML + inline pour ne jamais déborder)
        $wp_admin_bar->add_node(array(
            'id'    => 'midh-dashboard-home',
            'title' => '<span class="midh-ab-brand" style="display:inline-flex;align-items:center;gap:7px;"><img src="' . $icon_url . '" alt="MIDH" width="20" height="20" class="midh-ab-logo" style="width:20px !important;height:20px !important;max-width:20px !important;max-height:20px !important;object-fit:contain;border-radius:4px;display:inline-block;" /><span>MIDH Workspace</span></span>',
            'href'  => admin_url('index.php'),
            'meta'  => array(
                'title' => 'Retourner au tableau de bord MIDH Workspace'
            )
        ));

        // Badge de rôle dynamique
        $role_labels = array(
            'admin'       => 'Admin',
            'editor'      => 'Édition',
            'author'      => 'Rédacteur',
            'contributor' => 'Contributeur',
        );
        $role_label = isset($role_labels[$profile]) ? $role_labels[$profile] : 'Membre';
        $wp_admin_bar->add_node(array(
            'id'    => 'midh-role-badge',
            'title' => '<span class="midh-ab-role-pill midh-ab-role-' . esc_attr($profile) . '">' . esc_html($role_label) . '</span>',
            'href'  => admin_url('index.php'),
        ));

        // Bouton d'accès direct au site public Next.js
        $wp_admin_bar->add_node(array(
            'id'    => 'midh-live-site',
            'title' => 'Site public ↗',
            'href'  => esc_url($frontend_url),
            'meta'  => array(
                'target' => '_blank',
                'title'  => 'Ouvrir le portail public midh-ci.org dans un nouvel onglet'
            )
        ));

        // Switch 1-clic Anti-Pub dans la barre supérieure (Administrateur uniquement)
        if ($profile === 'admin') {
            $ads_hidden = $this->is_admin_ads_hidden();
            $toggle_url = wp_nonce_url(admin_url('admin-post.php?action=midh_toggle_ads'), 'midh_toggle_ads_nonce');
            $wp_admin_bar->add_node(array(
                'id'    => 'midh-toggle-ads',
                'title' => $ads_hidden ? '🛡️ Anti-Pub' : '📢 Pubs ON',
                'href'  => esc_url($toggle_url),
                'meta'  => array(
                    'class' => $ads_hidden ? 'midh-ab-ads-on' : 'midh-ab-ads-off',
                    'title' => $ads_hidden
                        ? 'Anti-Pub ACTIF — Cliquer pour réafficher temporairement les bannières'
                        : 'Publicités visibles — Cliquer pour activer le mode Bureau Propre'
                )
            ));
        }
    }

    public function custom_admin_footer_text() {
        return '<span style="font-weight: 700; color: #059669;">MIDH Workspace</span> — Application de gestion institutionnelle du <strong>Mouvement Ivoirien des Droits Humains</strong> &copy; 2026.';
    }

    public function setup_midh_dashboard_hub() {
        global $wp_meta_boxes;

        // Vider TOUS les widgets WordPress / plugins tiers (Yoast, Site Kit, LWS, etc.) pour un tableau de bord léger
        if (isset($wp_meta_boxes['dashboard'])) {
            $wp_meta_boxes['dashboard'] = array();
        }

        // Ajouter notre Workspace Dynamique MIDH adapté au rôle
        wp_add_dashboard_widget(
            'midh_dashboard_hub_widget',
            'MIDH Workspace',
            array($this, 'render_midh_dashboard_hub')
        );
    }

    public function render_midh_dashboard_hub() {
        $profile      = $this->get_midh_user_profile();
        $current_user = wp_get_current_user();
        $display_name = !empty($current_user->first_name) ? $current_user->first_name : $current_user->display_name;
        $user_id      = (int) $current_user->ID;

        $frontend_url = rtrim(get_option('midh_frontend_url', 'https://www.midh-ci.org'), '/');
        if (empty($frontend_url) || strpos($frontend_url, 'localhost') !== false) {
            $frontend_url = 'https://www.midh-ci.org';
        }
        $revalidate_secret = get_option('midh_revalidate_token', '');
        $is_headless_ready = !empty($revalidate_secret) && !empty($frontend_url);
        $ads_hidden        = $this->is_admin_ads_hidden();

        // Compteurs publiés & en attente par type de contenu
        $get_counts = function ($pt) {
            $obj = wp_count_posts($pt);
            return array(
                'publish' => isset($obj->publish) ? (int) $obj->publish : 0,
                'pending' => isset($obj->pending) ? (int) $obj->pending : 0,
                'draft'   => isset($obj->draft) ? (int) $obj->draft : 0,
            );
        };

        $c_posts     = $get_counts('post');
        $c_projects  = $get_counts('midh_project');
        $c_docs      = $get_counts('midh_document');
        $c_gallery   = $get_counts('midh_gallery');
        $c_slides    = $get_counts('midh_slide');
        $c_partners  = $get_counts('midh_partner');
        $c_team      = $get_counts('midh_team');
        $c_subs      = $get_counts('midh_subscriber');
        $c_vols      = $get_counts('midh_volunteer');
        $c_donations = $get_counts('midh_donation');
        $media_obj   = wp_count_posts('attachment');
        $count_media = isset($media_obj->inherit) ? (int) $media_obj->inherit : 0;

        $total_pending = $c_posts['pending'] + $c_projects['pending'] + $c_docs['pending'] + $c_gallery['pending'] + $c_slides['pending'] + $c_partners['pending'];

        // Compteurs personnels pour Contributeur / Auteur
        $my_pending = 0;
        $my_drafts  = 0;
        $my_pub     = 0;
        if (in_array($profile, array('contributor', 'author'), true)) {
            $my_types = ($profile === 'author')
                ? array('post', 'midh_project', 'midh_gallery')
                : array('post', 'midh_project', 'midh_document', 'midh_gallery', 'midh_slide', 'midh_partner');
            $my_q = new WP_Query(array(
                'post_type'      => $my_types,
                'author'         => $user_id,
                'post_status'    => array('publish', 'pending', 'draft'),
                'posts_per_page' => 100,
                'fields'         => 'ids',
            ));
            foreach ($my_q->posts as $pid) {
                $st = get_post_status($pid);
                if ($st === 'pending') $my_pending++;
                elseif ($st === 'draft') $my_drafts++;
                elseif ($st === 'publish') $my_pub++;
            }
        }

        // Configuration visuelle & texte de bienvenue par rôle
        $hero_configs = array(
            'admin' => array(
                'badge'    => 'Administrateur · Accès complet',
                'subtitle' => 'Pilotez l’ensemble du portail institutionnel midh-ci.org, la synchronisation Next.js, les finances et les validations éditoriales.',
                'actions'  => array(
                    array('label' => '+ Rédiger une actualité', 'url' => admin_url('post-new.php'), 'primary' => true),
                    array('label' => '+ Nouveau projet', 'url' => admin_url('post-new.php?post_type=midh_project'), 'primary' => false),
                    array('label' => '+ Document PDF', 'url' => admin_url('post-new.php?post_type=midh_document'), 'primary' => false),
                    array('label' => '🛡️ Anti-Pub & Rôles', 'url' => admin_url('admin.php?page=midh-workspace-control'), 'primary' => false),
                ),
            ),
            'editor' => array(
                'badge'    => 'Pôle Édition & Secrétariat · Direction adjointe',
                'subtitle' => 'Publiez les actualités, projets, rapports et médias du MIDH, et validez les propositions soumises par les contributeurs.',
                'actions'  => array(
                    array('label' => '+ Rédiger une actualité', 'url' => admin_url('post-new.php'), 'primary' => true),
                    array('label' => '+ Nouveau projet', 'url' => admin_url('post-new.php?post_type=midh_project'), 'primary' => false),
                    array('label' => '+ Document PDF', 'url' => admin_url('post-new.php?post_type=midh_document'), 'primary' => false),
                    array('label' => '+ Photo / Vidéo', 'url' => admin_url('post-new.php?post_type=midh_gallery'), 'primary' => false),
                ),
            ),
            'author' => array(
                'badge'    => 'Espace Rédacteur · Publication autonome',
                'subtitle' => 'Rédigez, illustrez avec la médiathèque et publiez vos articles et programmes terrain avec l’aide de MIDH AI.',
                'actions'  => array(
                    array('label' => '+ Rédiger une actualité', 'url' => admin_url('post-new.php'), 'primary' => true),
                    array('label' => '+ Nouveau projet', 'url' => admin_url('post-new.php?post_type=midh_project'), 'primary' => false),
                    array('label' => '+ Photo / Vidéo', 'url' => admin_url('post-new.php?post_type=midh_gallery'), 'primary' => false),
                ),
            ),
            'contributor' => array(
                'badge'    => 'Espace Contributeur · Soumission à validation',
                'subtitle' => 'Proposez des actualités, programmes, documents ou visuels pour alimenter le site. Chaque proposition est relue puis publiée par l’équipe éditoriale.',
                'actions'  => array(
                    array('label' => '+ Proposer une actualité', 'url' => admin_url('post-new.php'), 'primary' => true),
                    array('label' => '+ Proposer un projet', 'url' => admin_url('post-new.php?post_type=midh_project'), 'primary' => false),
                    array('label' => '+ Proposer un document', 'url' => admin_url('post-new.php?post_type=midh_document'), 'primary' => false),
                    array('label' => '+ Proposer une photo', 'url' => admin_url('post-new.php?post_type=midh_gallery'), 'primary' => false),
                ),
            ),
        );
        $hero = isset($hero_configs[$profile]) ? $hero_configs[$profile] : $hero_configs['contributor'];

        // Cartes modules autorisées selon le rôle
        $cards = array();
        $cards[] = array(
            'icon' => '📰', 'title' => 'Articles & Actualités', 'value' => $c_posts['publish'],
            'pending' => $c_posts['pending'], 'accent' => '#059669',
            'manage_label' => 'Voir les articles', 'manage_url' => admin_url('edit.php'),
            'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Rédiger', 'add_url' => admin_url('post-new.php'),
        );
        $cards[] = array(
            'icon' => '🎯', 'title' => 'Projets & Programmes', 'value' => $c_projects['publish'],
            'pending' => $c_projects['pending'], 'accent' => '#0284C7',
            'manage_label' => 'Voir les projets', 'manage_url' => admin_url('edit.php?post_type=midh_project'),
            'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Nouveau', 'add_url' => admin_url('post-new.php?post_type=midh_project'),
        );

        if ($profile !== 'author') {
            $cards[] = array(
                'icon' => '📄', 'title' => 'Documents & Rapports', 'value' => $c_docs['publish'],
                'pending' => $c_docs['pending'], 'accent' => '#7C3AED',
                'manage_label' => 'Gérer les PDF', 'manage_url' => admin_url('edit.php?post_type=midh_document'),
                'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Ajouter', 'add_url' => admin_url('post-new.php?post_type=midh_document'),
            );
        }

        $cards[] = array(
            'icon' => '📸', 'title' => 'Galerie Photo & Vidéo', 'value' => $c_gallery['publish'],
            'pending' => $c_gallery['pending'], 'accent' => '#0D9488',
            'manage_label' => 'Gérer la galerie', 'manage_url' => admin_url('edit.php?post_type=midh_gallery'),
            'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Ajouter', 'add_url' => admin_url('post-new.php?post_type=midh_gallery'),
        );

        if ($profile !== 'author') {
            $cards[] = array(
                'icon' => '🎞️', 'title' => 'Diapositives Accueil', 'value' => $c_slides['publish'],
                'pending' => $c_slides['pending'], 'accent' => '#D97706',
                'manage_label' => 'Carrousel accueil', 'manage_url' => admin_url('edit.php?post_type=midh_slide'),
                'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Ajouter', 'add_url' => admin_url('post-new.php?post_type=midh_slide'),
            );
            $cards[] = array(
                'icon' => '🤝', 'title' => 'Partenaires', 'value' => $c_partners['publish'],
                'pending' => $c_partners['pending'], 'accent' => '#2563EB',
                'manage_label' => 'Voir partenaires', 'manage_url' => admin_url('edit.php?post_type=midh_partner'),
                'add_label' => $profile === 'contributor' ? '+ Proposer' : '+ Ajouter', 'add_url' => admin_url('post-new.php?post_type=midh_partner'),
            );
        }

        $cards[] = array(
            'icon' => '🖼️', 'title' => 'Bibliothèque Médias', 'value' => $count_media,
            'pending' => 0, 'accent' => '#475569',
            'manage_label' => 'Médiathèque', 'manage_url' => admin_url('upload.php'),
            'add_label' => '+ Téléverser', 'add_url' => admin_url('media-new.php'),
        );

        if (in_array($profile, array('admin', 'editor'), true)) {
            $cards[] = array(
                'icon' => '🏛️', 'title' => 'Équipe & Gouvernance', 'value' => $c_team['publish'],
                'pending' => 0, 'accent' => '#0F766E',
                'manage_label' => 'Organigramme', 'manage_url' => admin_url('edit.php?post_type=midh_team'),
                'add_label' => '+ Membre', 'add_url' => admin_url('post-new.php?post_type=midh_team'),
            );
            $cards[] = array(
                'icon' => '🙋', 'title' => 'Candidatures Bénévoles', 'value' => $c_vols['publish'],
                'pending' => 0, 'accent' => '#16A34A',
                'manage_label' => 'Voir bénévoles', 'manage_url' => admin_url('edit.php?post_type=midh_volunteer'),
                'add_label' => '📥 CSV', 'add_url' => wp_nonce_url(admin_url('admin-post.php?action=midh_export_volunteers'), 'midh_export_volunteers_nonce'),
            );
            $cards[] = array(
                'icon' => '✉️', 'title' => 'Abonnés Newsletter', 'value' => $c_subs['publish'],
                'pending' => 0, 'accent' => '#4F46E5',
                'manage_label' => 'Gérer abonnés', 'manage_url' => admin_url('edit.php?post_type=midh_subscriber'),
                'add_label' => '📥 CSV', 'add_url' => wp_nonce_url(admin_url('admin-post.php?action=midh_export_subscribers'), 'midh_export_subscribers_nonce'),
            );
        }

        if ($profile === 'admin') {
            $cards[] = array(
                'icon' => '💚', 'title' => 'Dons & Mécénat', 'value' => $c_donations['publish'],
                'pending' => 0, 'accent' => '#059669', 'badge' => 'Admin · Finances',
                'manage_label' => 'Registre des dons', 'manage_url' => admin_url('edit.php?post_type=midh_donation'),
                'add_label' => '📥 CSV', 'add_url' => wp_nonce_url(admin_url('admin-post.php?action=midh_export_donations'), 'midh_export_donations_nonce'),
            );
            $cards[] = array(
                'icon' => '⚡', 'title' => 'MIDH Headless & IA', 'value' => $is_headless_ready ? 'Actif' : 'À régler',
                'pending' => 0, 'accent' => '#0F172A', 'badge' => $is_headless_ready ? '● Synchronisé' : '○ En attente',
                'manage_label' => 'Réglages API', 'manage_url' => admin_url('admin.php?page=midh-headless-settings'),
                'add_label' => '🤖 MIDH AI', 'add_url' => admin_url('admin.php?page=midh-ai'),
            );
        }

        // Activité récente filtrée selon le rôle
        $recent_types = array('post', 'midh_project', 'midh_document', 'midh_gallery', 'midh_slide', 'midh_partner');
        if ($profile === 'author') {
            $recent_types = array('post', 'midh_project', 'midh_gallery');
        }
        $recent_args = array(
            'post_type'      => $recent_types,
            'post_status'    => array('publish', 'pending', 'draft'),
            'posts_per_page' => 6,
            'orderby'        => 'modified',
            'order'          => 'DESC',
        );
        if ($profile === 'contributor') {
            $recent_args['author'] = $user_id;
        }
        $recent_posts = get_posts($recent_args);

        $type_labels = array(
            'post'          => 'Actualité',
            'midh_project'  => 'Projet',
            'midh_document' => 'Document',
            'midh_gallery'  => 'Galerie',
            'midh_slide'    => 'Slide',
            'midh_partner'  => 'Partenaire',
        );
        $status_badges = array(
            'publish' => array('Publié', '#ECFDF5', '#065F46', '#A7F3D0'),
            'pending' => array('En attente', '#FEF3C7', '#92400E', '#FDE68A'),
            'draft'   => array('Brouillon', '#F1F5F9', '#475569', '#CBD5E1'),
        );
        ?>
        <div class="midh-ws-wrap">
            <?php if (isset($_GET['midh_restricted']) && $_GET['midh_restricted'] === '1') : ?>
                <div class="midh-ws-toast midh-ws-toast-warn">
                    <span>🔒</span>
                    <span>Cette section est réservée à un autre niveau d’accès. Vous avez été redirigé vers votre espace de travail.</span>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['midh_ads_toggled']) && $profile === 'admin') : ?>
                <div class="midh-ws-toast midh-ws-toast-ok">
                    <span><?php echo $_GET['midh_ads_toggled'] === '1' ? '🛡️' : '📢'; ?></span>
                    <span><?php echo $_GET['midh_ads_toggled'] === '1' ? 'Mode Bureau Propre activé : les publicités et bannières tierces sont désormais masquées.' : 'Mode Bureau Propre désactivé : les notices des extensions sont temporairement visibles.'; ?></span>
                </div>
            <?php endif; ?>

            <!-- 1. En-tête applicatif personnalisé -->
            <div class="midh-ws-hero">
                <div class="midh-ws-hero-top">
                    <span class="midh-ws-role-chip"><?php echo esc_html($hero['badge']); ?></span>
                    <span class="midh-ws-date"><?php echo esc_html(date_i18n('l j F Y')); ?></span>
                </div>
                <h2>Bonjour, <?php echo esc_html($display_name); ?> 👋</h2>
                <p><?php echo esc_html($hero['subtitle']); ?></p>
                <div class="midh-ws-actions">
                    <?php foreach ($hero['actions'] as $act) : ?>
                        <a href="<?php echo esc_url($act['url']); ?>" class="<?php echo !empty($act['primary']) ? 'midh-ws-btn-primary' : 'midh-ws-btn-secondary'; ?>">
                            <?php echo esc_html($act['label']); ?>
                        </a>
                    <?php endforeach; ?>
                    <a href="<?php echo esc_url($frontend_url); ?>" target="_blank" rel="noopener" class="midh-ws-btn-ghost">
                        🌐 Voir midh-ci.org ↗
                    </a>
                </div>
            </div>

            <!-- 2. Widget File de validation (Admin & Éditeur) OU Suivi mes soumissions (Contributeur) -->
            <?php if (in_array($profile, array('admin', 'editor'), true)) : ?>
                <div class="midh-ws-review-bar <?php echo $total_pending > 0 ? 'has-pending' : 'is-clear'; ?>">
                    <div class="midh-ws-review-left">
                        <span class="midh-ws-review-icon"><?php echo $total_pending > 0 ? '⏳' : '✅'; ?></span>
                        <div>
                            <strong>
                                <?php echo $total_pending > 0
                                    ? sprintf('%d contenu(s) soumis par les contributeurs en attente de validation', $total_pending)
                                    : 'File de validation éditoriale à jour'; ?>
                            </strong>
                            <p>
                                <?php echo $total_pending > 0
                                    ? 'Relisez puis cliquez sur « Publier » pour les mettre en ligne sur midh-ci.org.'
                                    : 'Aucune proposition en attente de relecture pour le moment.'; ?>
                            </p>
                        </div>
                    </div>
                    <?php if ($total_pending > 0) : ?>
                        <div class="midh-ws-review-links">
                            <?php if ($c_posts['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending')); ?>">Articles (<?php echo $c_posts['pending']; ?>)</a>
                            <?php endif; ?>
                            <?php if ($c_projects['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending&post_type=midh_project')); ?>">Projets (<?php echo $c_projects['pending']; ?>)</a>
                            <?php endif; ?>
                            <?php if ($c_docs['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending&post_type=midh_document')); ?>">Documents (<?php echo $c_docs['pending']; ?>)</a>
                            <?php endif; ?>
                            <?php if ($c_gallery['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending&post_type=midh_gallery')); ?>">Galerie (<?php echo $c_gallery['pending']; ?>)</a>
                            <?php endif; ?>
                            <?php if ($c_slides['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending&post_type=midh_slide')); ?>">Slides (<?php echo $c_slides['pending']; ?>)</a>
                            <?php endif; ?>
                            <?php if ($c_partners['pending'] > 0) : ?>
                                <a href="<?php echo esc_url(admin_url('edit.php?post_status=pending&post_type=midh_partner')); ?>">Partenaires (<?php echo $c_partners['pending']; ?>)</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($profile === 'contributor') : ?>
                <div class="midh-ws-contrib-summary">
                    <div class="midh-ws-mini-kpi">
                        <span class="midh-ws-mini-label">📝 Mes brouillons</span>
                        <span class="midh-ws-mini-val"><?php echo esc_html($my_drafts); ?></span>
                    </div>
                    <div class="midh-ws-mini-kpi is-amber">
                        <span class="midh-ws-mini-label">⏳ En attente de validation</span>
                        <span class="midh-ws-mini-val"><?php echo esc_html($my_pending); ?></span>
                    </div>
                    <div class="midh-ws-mini-kpi is-green">
                        <span class="midh-ws-mini-label">✅ Mes contenus publiés</span>
                        <span class="midh-ws-mini-val"><?php echo esc_html($my_pub); ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 3. Grille modulaire légère (uniquement les modules autorisés) -->
            <div class="midh-ws-grid">
                <?php foreach ($cards as $card) : ?>
                    <div class="midh-ws-card" style="--card-accent: <?php echo esc_attr($card['accent']); ?>;">
                        <div class="midh-ws-card-top">
                            <span class="midh-ws-card-icon"><?php echo $card['icon']; ?></span>
                            <span class="midh-ws-card-title"><?php echo esc_html($card['title']); ?></span>
                            <?php if (!empty($card['pending']) && in_array($profile, array('admin', 'editor'), true)) : ?>
                                <span class="midh-ws-pending-pill"><?php echo (int) $card['pending']; ?> à valider</span>
                            <?php elseif (!empty($card['badge'])) : ?>
                                <span class="midh-ws-info-pill"><?php echo esc_html($card['badge']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="midh-ws-card-value"><?php echo esc_html($card['value']); ?></div>
                        <div class="midh-ws-card-footer">
                            <a href="<?php echo esc_url($card['manage_url']); ?>" class="midh-ws-link"><?php echo esc_html($card['manage_label']); ?> &rarr;</a>
                            <a href="<?php echo esc_url($card['add_url']); ?>" class="midh-ws-quick"><?php echo esc_html($card['add_label']); ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- 4. Double Widget inférieur : Activité récente + Panneau Outils & Guide -->
            <div class="midh-ws-widgets-row">
                <div class="midh-ws-panel">
                    <div class="midh-ws-panel-head">
                        <h3>🕒 <?php echo $profile === 'contributor' ? 'Mes dernières propositions' : 'Activité récente du portail'; ?></h3>
                        <span class="midh-ws-panel-sub">6 derniers contenus</span>
                    </div>
                    <?php if (!empty($recent_posts)) : ?>
                        <ul class="midh-ws-activity-list">
                            <?php foreach ($recent_posts as $rp) :
                                $pt_label = isset($type_labels[$rp->post_type]) ? $type_labels[$rp->post_type] : $rp->post_type;
                                $st_info  = isset($status_badges[$rp->post_status]) ? $status_badges[$rp->post_status] : $status_badges['draft'];
                                $edit_lnk = get_edit_post_link($rp->ID);
                                ?>
                                <li>
                                    <div class="midh-ws-act-main">
                                        <span class="midh-ws-act-type"><?php echo esc_html($pt_label); ?></span>
                                        <span class="midh-ws-act-title"><?php echo esc_html($rp->post_title ? $rp->post_title : '(Sans titre)'); ?></span>
                                    </div>
                                    <div class="midh-ws-act-meta">
                                        <span class="midh-ws-status-pill" style="background:<?php echo $st_info[1]; ?>; color:<?php echo $st_info[2]; ?>; border-color:<?php echo $st_info[3]; ?>;">
                                            <?php echo esc_html($st_info[0]); ?>
                                        </span>
                                        <?php if ($edit_lnk) : ?>
                                            <a href="<?php echo esc_url($edit_lnk); ?>" class="midh-ws-act-edit">Ouvrir</a>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <p class="midh-ws-empty">Aucun contenu enregistré pour le moment. Utilisez les boutons ci-dessus pour démarrer.</p>
                    <?php endif; ?>
                </div>

                <div class="midh-ws-panel">
                    <div class="midh-ws-panel-head">
                        <h3>✨ Assistant &amp; Guide rapide</h3>
                        <span class="midh-ws-panel-sub">MIDH Workspace</span>
                    </div>
                    <div class="midh-ws-tips">
                        <div class="midh-ws-tip">
                            <strong>🤖 Rédiger plus vite avec MIDH AI</strong>
                            <p>Dans chaque écran d’article ou de projet, utilisez l’encadré <em>MIDH AI</em> à droite pour générer un brouillon, 5 titres ou corriger le style juridique.</p>
                        </div>
                        <?php if ($profile === 'contributor') : ?>
                            <div class="midh-ws-tip">
                                <strong>⏳ Comment fonctionne la validation ?</strong>
                                <p>Lorsque vous cliquez sur <em>Soumettre à la relecture</em>, votre contenu est envoyé automatiquement à l’Éditeur ou l’Administrateur qui le publie sur le site.</p>
                            </div>
                        <?php elseif ($profile === 'admin') : ?>
                            <div class="midh-ws-tip">
                                <strong>🛡️ Contrôle Anti-Publicités : <?php echo $ads_hidden ? 'Actif' : 'Désactivé'; ?></strong>
                                <p>Activez ou désactivez à tout moment l’affichage des notices d’extensions depuis le menu <a href="<?php echo esc_url(admin_url('admin.php?page=midh-workspace-control')); ?>">Anti-Pub &amp; Rôles</a> ou le bouton en haut de l’écran.</p>
                            </div>
                        <?php else : ?>
                            <div class="midh-ws-tip">
                                <strong>⚡ Publication instantanée sur midh-ci.org</strong>
                                <p>Dès que vous cliquez sur <em>Publier</em> ou <em>Mettre à jour</em>, le portail public Next.js se synchronise automatiquement.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * 7. OPTIMISATION & CONVERSION AUTOMATIQUE DES IMAGES EN WEBP
     */
    public function force_webp_output_format($formats) {
        $formats['image/jpeg'] = 'image/webp';
        $formats['image/jpg']  = 'image/webp';
        $formats['image/png']  = 'image/webp';
        return $formats;
    }

    public function optimize_webp_quality($quality, $mime_type) {
        if ($mime_type === 'image/webp') {
            return 85; // Compression WebP optimale (haute fidélité visuelle, poids divisé par 4)
        }
        return $quality;
    }

    public function convert_uploaded_image_to_webp($upload) {
        if (isset($upload['type']) && in_array($upload['type'], array('image/jpeg', 'image/jpg', 'image/png'), true)) {
            $file_path = $upload['file'];

            // Vérifier que l'éditeur d'image WordPress supporte la conversion WebP
            $editor = wp_get_image_editor($file_path);
            if (!is_wp_error($editor) && $editor->supports_mime_type('image/webp')) {
                $file_info = pathinfo($file_path);
                $unique_webp_name = wp_unique_filename($file_info['dirname'], $file_info['filename'] . '.webp');
                $webp_path = trailingslashit($file_info['dirname']) . $unique_webp_name;

                // Sauvegarder directement au format WebP
                $saved = $editor->save($webp_path, 'image/webp');
                if (!is_wp_error($saved)) {
                    // Supprimer l'original non optimisé de manière sécurisée
                    $upload_dir = wp_upload_dir();
                    $real_src = realpath($file_path);
                    $real_base = realpath($upload_dir['basedir']);
                    if ($file_path !== $webp_path && $real_src && $real_base && strpos($real_src, $real_base) === 0) {
                        wp_delete_file($file_path);
                    }

                    $upload['file'] = $webp_path;
                    $upload['url']  = str_replace('/' . $file_info['basename'], '/' . $unique_webp_name, $upload['url']);
                    $upload['type'] = 'image/webp';
                }
            }
        }
        return $upload;
    }

    /**
     * Boîtes de métadonnées personnalisées pour l'administration MIDH Studio
     */
    public function register_midh_meta_boxes() {
        add_meta_box(
            'midh_project_details',
            __('📌 Paramètres du Projet & Affichage Carrousel', 'midh-headless'),
            array($this, 'render_project_meta_box'),
            'midh_project',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_document_details',
            __('📄 Paramètres du Document / Rapport PDF', 'midh-headless'),
            array($this, 'render_document_meta_box'),
            'midh_document',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_team_details',
            __('👤 Profil & Fonction Officielle du Responsable (Organigramme MIDH)', 'midh-headless'),
            array($this, 'render_team_meta_box'),
            'midh_team',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_slide_details',
            __('🖼️ Paramètres de la Diapositive (Carrousel Accueil)', 'midh-headless'),
            array($this, 'render_slide_meta_box'),
            'midh_slide',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_gallery_details',
            __('📸 Paramètres du Média (Photo ou Vidéo & Affichage Accueil)', 'midh-headless'),
            array($this, 'render_gallery_meta_box'),
            'midh_gallery',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_donation_details',
            __('💚 Fiche Officielle du Donateur & Transaction', 'midh-headless'),
            array($this, 'render_donation_meta_box'),
            'midh_donation',
            'normal',
            'high'
        );

        add_meta_box(
            'midh_volunteer_details',
            __('🤝 Fiche Complète de la Candidature Bénévole MIDH', 'midh-headless'),
            array($this, 'render_volunteer_meta_box'),
            'midh_volunteer',
            'normal',
            'high'
        );
    }

    public function render_project_meta_box($post) {
        wp_nonce_field('midh_project_meta_save', 'midh_project_nonce');
        $status = get_post_meta($post->ID, 'status', true) ?: 'actif';
        $period = get_post_meta($post->ID, 'period', true) ?: '';
        $location = get_post_meta($post->ID, 'location', true) ?: '';
        ?>
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; padding: 12px 0;">
            <div>
                <label for="midh_project_status" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                    Statut du projet :
                </label>
                <select name="midh_project_status" id="midh_project_status" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7;">
                    <option value="actif" <?php selected($status, 'actif'); ?>>🟢 Projet actif</option>
                    <option value="cloture" <?php selected($status, 'cloture'); ?>>⚪ Projet clôturé</option>
                    <option value="terrain" <?php selected($status, 'terrain'); ?>>📣 Action de terrain</option>
                    <option value="plaidoyer" <?php selected($status, 'plaidoyer'); ?>>⚖️ Plaidoyer actif</option>
                </select>
                <p style="font-size: 12px; color: #666; margin-top: 4px;">Badge affiché sur la carte du carrousel.</p>
            </div>
            <div>
                <label for="midh_project_period" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                    Période d'exécution :
                </label>
                <input type="text" name="midh_project_period" id="midh_project_period" value="<?php echo esc_attr($period); ?>" placeholder="ex: 2025 - 2026 ou En cours" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 8px;" />
                <p style="font-size: 12px; color: #666; margin-top: 4px;">Année(s) ou durée d'exercice.</p>
            </div>
            <div>
                <label for="midh_project_location" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                    Zone géographique :
                </label>
                <input type="text" name="midh_project_location" id="midh_project_location" value="<?php echo esc_attr($location); ?>" placeholder="ex: Abidjan, Bouaké, Daloa" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 8px;" />
                <p style="font-size: 12px; color: #666; margin-top: 4px;">Localités ou zone d'impact terrain.</p>
            </div>
        </div>
        <div style="background: #f6faf5; border-left: 4px solid #006b1f; padding: 10px 14px; border-radius: 4px; margin-top: 8px;">
            <p style="margin: 0; font-size: 13px; color: #2d4336;">
                💡 <strong>Image de couverture :</strong> Utilisez la case <em>« Image mise en avant »</em> dans la colonne de droite de WordPress pour ajouter la photo officielle du projet.
            </p>
        </div>
        <?php
    }

    /**
     * Schéma de validation et de typage strict des requêtes entrantes (Input Schema Boundary Validation)
     */
    private static function validate_request_payload(array $payload, array $schema): array {
        $validated = array();
        foreach ($schema as $field => $rules) {
            if (!isset($payload[$field])) {
                if (array_key_exists('default', $rules)) {
                    $validated[$field] = $rules['default'];
                }
                continue;
            }

            $raw = $payload[$field];
            $type = isset($rules['type']) ? $rules['type'] : 'string';

            if ($type === 'string') {
                if (!is_string($raw)) {
                    continue;
                }
                $sanitized = isset($rules['sanitize']) && $rules['sanitize'] === 'url'
                    ? esc_url_raw(wp_unslash($raw))
                    : sanitize_text_field(wp_unslash($raw));

                if (isset($rules['validate']) && $rules['validate'] === 'url') {
                    if ($sanitized !== '') {
                        $ascii_check = preg_replace_callback('/[^\x20-\x7E]/', function($m) {
                            return rawurlencode($m[0]);
                        }, str_replace(' ', '%20', $sanitized));
                        if (!preg_match('#^https?://#i', $sanitized) || !filter_var($ascii_check, FILTER_VALIDATE_URL)) {
                            $sanitized = '';
                        }
                    }
                }

                if (isset($rules['enum']) && is_array($rules['enum'])) {
                    if (!in_array($sanitized, $rules['enum'], true)) {
                        $sanitized = isset($rules['default']) ? $rules['default'] : '';
                    }
                }

                if (isset($rules['max_length']) && is_int($rules['max_length'])) {
                    if (mb_strlen($sanitized) > $rules['max_length']) {
                        $sanitized = mb_substr($sanitized, 0, $rules['max_length']);
                    }
                }

                $validated[$field] = $sanitized;
            } elseif ($type === 'int') {
                if (is_numeric($raw)) {
                    $val = absint($raw);
                    if (isset($rules['min']) && $val < $rules['min']) {
                        $val = $rules['min'];
                    }
                    if (isset($rules['max']) && $val > $rules['max']) {
                        $val = $rules['max'];
                    }
                    $validated[$field] = $val;
                }
            }
        }
        return $validated;
    }

    public function save_midh_project_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Définition explicite du schéma d'entrée à la frontière de l'API
        $schema = array(
            'midh_project_nonce'    => array('type' => 'string', 'max_length' => 100),
            'midh_project_status'   => array('type' => 'string', 'enum' => array('actif', 'cloture', 'terrain', 'plaidoyer'), 'default' => 'actif'),
            'midh_project_period'   => array('type' => 'string', 'max_length' => 100),
            'midh_project_location' => array('type' => 'string', 'max_length' => 255),
        );
        $clean = self::validate_request_payload($_POST, $schema);

        $nonce = isset($clean['midh_project_nonce']) ? $clean['midh_project_nonce'] : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'midh_project_meta_save')) {
            return;
        }

        $allowed_statuses = array(
            'actif'     => 'Projet actif',
            'cloture'   => 'Projet clôturé',
            'terrain'   => 'Action de terrain',
            'plaidoyer' => 'Plaidoyer actif',
        );

        if (isset($clean['midh_project_status'])) {
            $status = $clean['midh_project_status'];
            update_post_meta($post_id, 'status', $status);
            update_post_meta($post_id, 'status_label', isset($allowed_statuses[$status]) ? $allowed_statuses[$status] : 'Projet actif');
        }

        if (isset($clean['midh_project_period'])) {
            update_post_meta($post_id, 'period', $clean['midh_project_period']);
        }

        if (isset($clean['midh_project_location'])) {
            update_post_meta($post_id, 'location', $clean['midh_project_location']);
        }
    }

    public function render_document_meta_box($post) {
        wp_nonce_field('midh_document_meta_save', 'midh_document_nonce');
        $file_url = get_post_meta($post->ID, 'file_url', true) ?: '';
        $file_size = get_post_meta($post->ID, 'file_size', true) ?: '';
        $file_format = get_post_meta($post->ID, 'file_format', true) ?: 'PDF';
        $category = get_post_meta($post->ID, 'category', true) ?: 'rapport_annuel';
        $pub_date = get_post_meta($post->ID, 'publication_date', true) ?: date_i18n('F Y');
        $file_name = $file_url ? basename(parse_url($file_url, PHP_URL_PATH)) : '';
        ?>
        <div style="background: #ffffff; padding: 6px 0;">
            <!-- Zone de téléversement Media Library PDF -->
            <div style="background: #f8faf9; border: 2px dashed #006b1f; border-radius: 12px; padding: 22px; text-align: center; margin-bottom: 20px;">
                <div style="font-size: 38px; margin-bottom: 8px;">📄</div>
                <h4 style="margin: 0 0 6px 0; font-size: 15px; color: #0B3827; font-weight: 700;">
                    Fichier PDF du Rapport ou Document Officiel
                </h4>
                <p style="margin: 0 0 14px 0; font-size: 13px; color: #555;">
                    Téléversez le document PDF directement ou choisissez un fichier existant depuis la médiathèque WordPress.
                </p>

                <div id="midh_doc_preview_box" style="<?php echo $file_url ? 'display: inline-flex;' : 'display: none;'; ?> margin-bottom: 14px; background: #eef7f0; border: 1px solid #c2e2c9; border-radius: 8px; padding: 10px 16px; align-items: center; gap: 10px; max-width: 90%;">
                    <span class="dashicons dashicons-pdf" style="color: #c92a2a; font-size: 22px; width: 22px; height: 22px;"></span>
                    <span id="midh_doc_preview_name" style="font-weight: 600; color: #0B3827; font-size: 13px; word-break: break-all;">
                        <?php echo esc_html($file_name ?: 'Document PDF sélectionné'); ?>
                    </span>
                    <a id="midh_doc_preview_link" href="<?php echo esc_url($file_url); ?>" target="_blank" rel="noopener noreferrer" style="color: #006b1f; font-size: 12px; text-decoration: underline; margin-left: 6px;">
                        Tester l'ouverture du PDF &nearr;
                    </a>
                </div>

                <div>
                    <button type="button" id="midh_upload_doc_btn" class="button button-primary" style="background: #006b1f; border-color: #005217; padding: 6px 18px; font-weight: 600; font-size: 13px;">
                        <?php echo $file_url ? '📄 Remplacer le fichier PDF' : '📄 Téléverser / Choisir le fichier PDF'; ?>
                    </button>
                    <button type="button" id="midh_remove_doc_btn" class="button" style="<?php echo $file_url ? '' : 'display:none;'; ?> color: #b32d2e; border-color: #e0a3a3; margin-left: 8px;">
                        Supprimer le fichier
                    </button>
                </div>
            </div>

            <!-- Grille de métadonnées -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div style="grid-column: span 2;">
                    <label for="midh_doc_file_url" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        URL directe du fichier PDF :
                    </label>
                    <input type="url" name="midh_doc_file_url" id="midh_doc_file_url" value="<?php echo esc_url($file_url); ?>" placeholder="https://.../document.pdf" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 10px;" />
                    <p style="font-size: 11px; color: #666; margin: 4px 0 0 0;">Ce champ est automatiquement rempli lorsque vous sélectionnez un fichier ci-dessus.</p>
                </div>

                <div>
                    <label for="midh_doc_category" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        Catégorie / Badge du document :
                    </label>
                    <select name="midh_doc_category" id="midh_doc_category" style="width: 100%; min-height: 40px; height: auto; padding: 6px 32px 6px 12px; line-height: 1.45; border-radius: 6px; border: 1px solid #c3d0c7;">
                        <option value="rapport_annuel" <?php selected($category, 'rapport_annuel'); ?>>📊 Rapport annuel d'activités</option>
                        <option value="declaration" <?php selected($category, 'declaration'); ?>>⚖️ Déclaration &amp; Communiqué officiel</option>
                        <option value="guide" <?php selected($category, 'guide'); ?>>📘 Guide juridique &amp; Manuel citoyen</option>
                        <option value="etude" <?php selected($category, 'etude'); ?>>📑 Étude thématique &amp; Enquête</option>
                    </select>
                </div>

                <div>
                    <label for="midh_doc_file_size" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        Taille du document (ex: 2.4 Mo) :
                    </label>
                    <input type="text" name="midh_doc_file_size" id="midh_doc_file_size" value="<?php echo esc_attr($file_size); ?>" placeholder="ex: 2.4 Mo" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 10px;" />
                    <p style="font-size: 11px; color: #666; margin: 4px 0 0 0;">Calculée automatiquement lors de la sélection du fichier.</p>
                </div>

                <div>
                    <label for="midh_doc_pub_date" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        Date de publication (ex: Octobre 2026) :
                    </label>
                    <input type="text" name="midh_doc_pub_date" id="midh_doc_pub_date" value="<?php echo esc_attr($pub_date); ?>" placeholder="ex: Octobre 2026" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 10px;" />
                </div>

                <div>
                    <label for="midh_doc_file_format" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        Format de fichier (ex: PDF) :
                    </label>
                    <input type="text" name="midh_doc_file_format" id="midh_doc_file_format" value="<?php echo esc_attr($file_format); ?>" placeholder="PDF" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7; padding: 0 10px;" />
                </div>
            </div>

            <div style="background: #f6faf5; border-left: 4px solid #006b1f; padding: 12px 14px; border-radius: 4px; margin-top: 16px;">
                <p style="margin: 0; font-size: 13px; color: #2d4336;">
                    💡 <strong>Description du document :</strong> Renseignez le champ <em>« Extrait »</em> ou rédigez une courte présentation dans le corps principal de l'article pour résumer les conclusions ou le sujet du document. Ce texte apparaîtra sur la carte de téléchargement.
                </p>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            var docUploader;
            $('#midh_upload_doc_btn').on('click', function(e) {
                e.preventDefault();
                if (typeof wp === 'undefined' || !wp.media) {
                    alert('La médiathèque est en cours de chargement. Rechargez la page (Ctrl+F5) puis réessayez.');
                    return;
                }
                if (docUploader) {
                    docUploader.open();
                    return;
                }
                docUploader = wp.media({
                    title: 'Sélectionner ou téléverser le document PDF',
                    button: { text: 'Insérer ce document PDF' },
                    multiple: false
                });
                docUploader.on('select', function() {
                    var attachment = docUploader.state().get('selection').first().toJSON();
                    var url = attachment.url || '';
                    $('#midh_doc_file_url').val(url);

                    // Calcul de la taille lisible
                    if (attachment.filesizeHumanReadable) {
                        $('#midh_doc_file_size').val(attachment.filesizeHumanReadable);
                    } else if (attachment.filesizeInBytes) {
                        var bytes = attachment.filesizeInBytes;
                        var sizeStr = bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' Mo' : Math.round(bytes / 1024) + ' Ko';
                        $('#midh_doc_file_size').val(sizeStr);
                    }

                    // Format de fichier
                    if (attachment.filename && attachment.filename.toLowerCase().endsWith('.docx')) {
                        $('#midh_doc_file_format').val('DOCX');
                    } else {
                        $('#midh_doc_file_format').val('PDF');
                    }

                    // Auto-remplissage du titre si vide
                    var titleInput = $('#title');
                    if (titleInput.length && !titleInput.val().trim() && attachment.title) {
                        titleInput.val(attachment.title);
                    }

                    // Aperçu du document
                    $('#midh_doc_preview_name').text(attachment.filename || attachment.title || 'Fichier PDF');
                    $('#midh_doc_preview_link').attr('href', url);
                    $('#midh_doc_preview_box').css('display', 'inline-flex');
                    $('#midh_remove_doc_btn').show();
                    $('#midh_upload_doc_btn').html('📄 Remplacer le fichier PDF');
                });
                docUploader.open();
            });

            $('#midh_remove_doc_btn').on('click', function(e) {
                e.preventDefault();
                $('#midh_doc_file_url').val('');
                $('#midh_doc_file_size').val('');
                $('#midh_doc_preview_box').hide();
                $(this).hide();
                $('#midh_upload_doc_btn').html('📄 Téléverser / Choisir le fichier PDF');
            });
        });
        </script>
        <?php
    }

    public function save_midh_document_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Définition explicite du schéma d'entrée à la frontière de l'API
        $schema = array(
            'midh_document_nonce'  => array('type' => 'string', 'max_length' => 100),
            'midh_doc_file_url'    => array('type' => 'string', 'sanitize' => 'url', 'validate' => 'url'),
            'midh_doc_category'    => array('type' => 'string', 'enum' => array('rapport_annuel', 'declaration', 'guide', 'etude'), 'default' => 'rapport_annuel'),
            'midh_doc_file_size'   => array('type' => 'string', 'max_length' => 50),
            'midh_doc_file_format' => array('type' => 'string', 'max_length' => 20),
            'midh_doc_pub_date'    => array('type' => 'string', 'max_length' => 100),
        );
        $clean = self::validate_request_payload($_POST, $schema);

        $nonce = isset($clean['midh_document_nonce']) ? $clean['midh_document_nonce'] : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'midh_document_meta_save')) {
            return;
        }

        if (isset($clean['midh_doc_file_url'])) {
            update_post_meta($post_id, 'file_url', $clean['midh_doc_file_url']);
        }

        if (isset($clean['midh_doc_category'])) {
            $cat = $clean['midh_doc_category'];
            update_post_meta($post_id, 'category', $cat);
            $cat_labels = array(
                'rapport_annuel' => 'Rapport annuel',
                'declaration'    => 'Déclaration officielle',
                'guide'          => 'Guide & Manuel',
                'etude'          => 'Étude thématique',
            );
            $cat_label = isset($cat_labels[$cat]) ? $cat_labels[$cat] : 'Rapport annuel';
            update_post_meta($post_id, 'category_label', $cat_label);
        }

        if (isset($clean['midh_doc_file_size'])) {
            update_post_meta($post_id, 'file_size', $clean['midh_doc_file_size']);
        }

        if (isset($clean['midh_doc_file_format'])) {
            update_post_meta($post_id, 'file_format', $clean['midh_doc_file_format']);
        }

        if (isset($clean['midh_doc_pub_date'])) {
            update_post_meta($post_id, 'publication_date', $clean['midh_doc_pub_date']);
        }
    }

    public function render_team_meta_box($post) {
        wp_nonce_field('midh_team_meta_save', 'midh_team_nonce');
        $mandate_status = get_post_meta($post->ID, 'mandate_status', true) ?: 'actuel';
        $mandate_period = get_post_meta($post->ID, 'mandate_period', true) ?: '';
        $role = get_post_meta($post->ID, 'role', true) ?: '';
        $photo_url = get_post_meta($post->ID, 'photo_url', true) ?: '';
        if (!$photo_url && has_post_thumbnail($post->ID)) {
            $photo_url = get_the_post_thumbnail_url($post->ID, 'large');
        }
        $biography = get_post_meta($post->ID, 'biography', true) ?: '';
        $email = get_post_meta($post->ID, 'email', true) ?: '';
        $linkedin = get_post_meta($post->ID, 'linkedin', true) ?: '';
        $twitter = get_post_meta($post->ID, 'twitter', true) ?: '';
        ?>
        <style>
            .midh-profile-app {
                display: grid;
                grid-template-columns: 240px 1fr;
                gap: 24px;
                padding: 14px 0;
            }
            @media (max-width: 820px) {
                .midh-profile-app {
                    grid-template-columns: 1fr;
                }
            }
            .midh-photo-box {
                background: #f8fafc;
                border: 2px dashed #cbd5e1;
                border-radius: 12px;
                padding: 16px;
                text-align: center;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: flex-start;
            }
            .midh-photo-preview {
                width: 170px;
                height: 220px;
                border-radius: 10px;
                object-fit: cover;
                border: 3px solid #006b1f;
                box-shadow: 0 4px 12px rgba(0,0,0,0.08);
                margin-bottom: 12px;
                background: #e2e8f0;
            }
            .midh-photo-placeholder {
                width: 170px;
                height: 220px;
                border-radius: 10px;
                background: #f1f5f9;
                border: 2px dashed #94a3b8;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                color: #64748b;
                margin-bottom: 12px;
            }
            .midh-field-group {
                margin-bottom: 16px;
            }
            .midh-label {
                display: block;
                font-weight: 700;
                color: #0B3827;
                font-size: 13px;
                margin-bottom: 6px;
            }
            .midh-input {
                width: 100%;
                height: 38px;
                border-radius: 6px;
                border: 1px solid #cbd5e1;
                padding: 0 10px;
                font-size: 14px;
                box-sizing: border-box;
            }
            .midh-input:focus, .midh-textarea:focus {
                border-color: #006b1f !important;
                outline: 2px solid rgba(0,107,31,0.2) !important;
            }
            .midh-textarea {
                width: 100%;
                border-radius: 6px;
                border: 1px solid #cbd5e1;
                padding: 8px 10px;
                font-size: 13px;
                box-sizing: border-box;
                resize: vertical;
            }
            .midh-social-grid {
                display: grid;
                grid-template-columns: 1fr 1fr 1fr;
                gap: 12px;
            }
            @media (max-width: 900px) {
                .midh-social-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        <div style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border-left: 4px solid #006b1f; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: #0B3827; font-size: 14px;">
                <span class="dashicons dashicons-id-alt" style="color: #006b1f; font-size: 20px;"></span>
                <?php _e('Fiche Profil du Responsable — Organigramme Officiel MIDH', 'midh-headless'); ?>
            </div>
            <p style="margin: 4px 0 0 0; font-size: 13px; color: #166534;">
                <?php _e('Renseignez les détails ci-dessous. Le résultat s\'affiche automatiquement sous forme de Carte Portrait moderne sur le site public Next.js (section Gouvernance).', 'midh-headless'); ?>
            </p>
        </div>

        <div class="midh-profile-app">
            <!-- Colonne Gauche : Photo de portrait -->
            <div class="midh-photo-box">
                <span class="midh-label"><?php _e('Photo de portrait officielle', 'midh-headless'); ?></span>
                
                <img id="midh_team_photo_img" src="<?php echo esc_url($photo_url); ?>" class="midh-photo-preview" style="<?php echo empty($photo_url) ? 'display:none;' : ''; ?>" alt="Aperçu photo" />
                
                <div id="midh_team_photo_empty" class="midh-photo-placeholder" style="<?php echo !empty($photo_url) ? 'display:none;' : ''; ?>">
                    <span class="dashicons dashicons-format-image" style="font-size: 40px; height: 40px; width: 40px; margin-bottom: 8px; color: #94a3b8;"></span>
                    <span style="font-size: 12px;"><?php _e('Aucune photo', 'midh-headless'); ?></span>
                </div>

                <input type="hidden" name="midh_team_photo_url" id="midh_team_photo_url" value="<?php echo esc_url($photo_url); ?>" />
                <input type="hidden" name="midh_team_photo_id" id="midh_team_photo_id" value="<?php echo esc_attr(get_post_thumbnail_id($post->ID)); ?>" />
                
                <div style="display: flex; flex-direction: column; gap: 6px; width: 100%;">
                    <button type="button" id="midh_upload_photo_btn" class="button button-primary" style="background: #006b1f; border-color: #006b1f; font-weight: 600;">
                        📸 <?php echo !empty($photo_url) ? __('Changer la photo', 'midh-headless') : __('Choisir une photo', 'midh-headless'); ?>
                    </button>
                    <button type="button" id="midh_remove_photo_btn" class="button" style="color: #b91c1c; <?php echo empty($photo_url) ? 'display:none;' : ''; ?>">
                        <?php _e('Retirer la photo', 'midh-headless'); ?>
                    </button>
                </div>
                <p style="font-size: 11px; color: #64748b; margin-top: 8px; line-height: 1.4;">
                    <?php _e('Format portrait recommandé (JPG/PNG/WebP).', 'midh-headless'); ?>
                </p>
            </div>

            <!-- Colonne Droite : Formulaire complet du profil -->
            <div>
                <!-- Statut du Mandat & Période d'exercice -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0;">
                    <div class="midh-field-group" style="margin-bottom: 0;">
                        <label for="midh_team_mandate_status" class="midh-label">
                            <?php _e('Statut du Mandat', 'midh-headless'); ?> <span style="color: #dc2626;">*</span>
                        </label>
                        <select name="midh_team_mandate_status" id="midh_team_mandate_status" class="midh-input" style="font-weight: 600;">
                            <option value="actuel" <?php selected($mandate_status, 'actuel'); ?>>🟢 Direction actuelle (Mandat en cours)</option>
                            <option value="ancien" <?php selected($mandate_status, 'ancien'); ?>>🏛️ Ancienne équipe dirigeante (Mandat précédent / Honoraire)</option>
                        </select>
                        <p style="font-size: 11px; color: #64748b; margin: 4px 0 0 0;">
                            <?php _e('Détermine l\'onglet d\'affichage ("Direction actuelle" ou "Anciennes équipes").', 'midh-headless'); ?>
                        </p>
                    </div>

                    <div class="midh-field-group" style="margin-bottom: 0;">
                        <label for="midh_team_mandate_period" class="midh-label">
                            <?php _e('Période du mandat (ex: 2018 – 2022)', 'midh-headless'); ?>
                        </label>
                        <input type="text" name="midh_team_mandate_period" id="midh_team_mandate_period" value="<?php echo esc_attr($mandate_period); ?>" class="midh-input" placeholder="ex: 2018 – 2022 ou 2024 – Présent" />
                        <p style="font-size: 11px; color: #64748b; margin: 4px 0 0 0;">
                            <?php _e('S\'affiche sur le badge supérieur de la carte.', 'midh-headless'); ?>
                        </p>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 16px;">
                    <div class="midh-field-group">
                        <label for="midh_team_role" class="midh-label">
                            <?php _e('Fonction / Poste officiel au sein du MIDH', 'midh-headless'); ?> <span style="color: #dc2626;">*</span>
                        </label>
                        <input type="text" name="midh_team_role" id="midh_team_role" value="<?php echo esc_attr($role); ?>" class="midh-input" placeholder="ex: Secrétaire Général, Président du CA..." required />
                        <p style="font-size: 11px; color: #64748b; margin: 4px 0 0 0;">
                            <?php _e('Ce titre s\'affiche dans le badge vert émeraude sur la carte.', 'midh-headless'); ?>
                        </p>
                    </div>

                    <div class="midh-field-group">
                        <label for="menu_order" class="midh-label">
                            <?php _e('Ordre hiérarchique', 'midh-headless'); ?>
                        </label>
                        <input type="number" name="menu_order" id="menu_order" value="<?php echo esc_attr($post->menu_order); ?>" class="midh-input" min="0" placeholder="1, 2, 3..." />
                        <p style="font-size: 11px; color: #64748b; margin: 4px 0 0 0;">
                            <?php _e('1 = Président, 2 = Secrétaire Général...', 'midh-headless'); ?>
                        </p>
                    </div>
                </div>

                <div class="midh-field-group">
                    <label for="midh_team_biography" class="midh-label">
                        <?php _e('Biographie courte / Présentation du parcours', 'midh-headless'); ?>
                    </label>
                    <textarea name="midh_team_biography" id="midh_team_biography" rows="3" class="midh-textarea" placeholder="ex: Juriste de formation, engagé depuis plus de 15 ans au sein du MIDH pour la défense des libertés fondamentales et l'assistance juridique de proximité..."><?php echo esc_textarea($biography); ?></textarea>
                    <p style="font-size: 11px; color: #64748b; margin: 4px 0 0 0;">
                        <?php _e('Résumé synthétique affiché sous le nom sur la carte.', 'midh-headless'); ?>
                    </p>
                </div>

                <div class="midh-field-group">
                    <label class="midh-label"><?php _e('Coordonnées & Réseaux Professionnels (optionnel)', 'midh-headless'); ?></label>
                    <div class="midh-social-grid">
                        <div>
                            <input type="email" name="midh_team_email" id="midh_team_email" value="<?php echo esc_attr($email); ?>" class="midh-input" placeholder="✉️ Email professionnel" />
                        </div>
                        <div>
                            <input type="url" name="midh_team_linkedin" id="midh_team_linkedin" value="<?php echo esc_url($linkedin); ?>" class="midh-input" placeholder="🔗 LinkedIn (https://...)" />
                        </div>
                        <div>
                            <input type="url" name="midh_team_twitter" id="midh_team_twitter" value="<?php echo esc_url($twitter); ?>" class="midh-input" placeholder="✖️ Twitter / X (https://...)" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            var mediaUploader;
            $('#midh_upload_photo_btn').on('click', function(e) {
                e.preventDefault();
                if (mediaUploader) {
                    mediaUploader.open();
                    return;
                }
                mediaUploader = wp.media({
                    title: 'Choisir la photo officielle du membre',
                    button: { text: 'Sélectionner cette photo' },
                    multiple: false,
                    library: { type: 'image' }
                });
                mediaUploader.on('select', function() {
                    var attachment = mediaUploader.state().get('selection').first().toJSON();
                    var url = attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
                    $('#midh_team_photo_url').val(url);
                    $('#midh_team_photo_id').val(attachment.id || '');
                    $('#midh_team_photo_img').attr('src', url).show();
                    $('#midh_team_photo_empty').hide();
                    $('#midh_remove_photo_btn').show();
                    $('#midh_upload_photo_btn').html('📸 Changer la photo');
                });
                mediaUploader.open();
            });

            $('#midh_remove_photo_btn').on('click', function(e) {
                e.preventDefault();
                $('#midh_team_photo_url').val('');
                $('#midh_team_photo_id').val('');
                $('#midh_team_photo_img').attr('src', '').hide();
                $('#midh_team_photo_empty').show();
                $(this).hide();
                $('#midh_upload_photo_btn').html('📸 Choisir une photo');
            });
        });
        </script>
        <?php
    }

    public function save_midh_team_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Définition explicite du schéma d'entrée à la frontière de l'API
        $schema = array(
            'midh_team_nonce'          => array('type' => 'string', 'max_length' => 100),
            'midh_team_mandate_status' => array('type' => 'string', 'max_length' => 20),
            'midh_team_mandate_period' => array('type' => 'string', 'max_length' => 80),
            'midh_team_role'           => array('type' => 'string', 'max_length' => 150),
            'midh_team_photo_url'      => array('type' => 'string', 'sanitize' => 'url', 'validate' => 'url'),
            'midh_team_biography'      => array('type' => 'string', 'max_length' => 1000),
            'midh_team_email'          => array('type' => 'string', 'max_length' => 120),
            'midh_team_linkedin'       => array('type' => 'string', 'sanitize' => 'url', 'validate' => 'url'),
            'midh_team_twitter'        => array('type' => 'string', 'sanitize' => 'url', 'validate' => 'url'),
            'menu_order'               => array('type' => 'int', 'min' => 0),
        );
        $clean = self::validate_request_payload($_POST, $schema);

        $nonce = isset($clean['midh_team_nonce']) ? $clean['midh_team_nonce'] : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'midh_team_meta_save')) {
            return;
        }

        if (isset($clean['midh_team_mandate_status'])) {
            $raw_st = strtolower(trim($clean['midh_team_mandate_status']));
            $clean_status = (strpos($raw_st, 'ancien') !== false || $raw_st === 'former') ? 'ancien' : 'actuel';
            update_post_meta($post_id, 'mandate_status', $clean_status);
        }

        if (isset($clean['midh_team_mandate_period'])) {
            update_post_meta($post_id, 'mandate_period', $clean['midh_team_mandate_period']);
        }

        if (isset($clean['midh_team_role'])) {
            update_post_meta($post_id, 'role', $clean['midh_team_role']);
        }

        $photo_url = isset($clean['midh_team_photo_url']) ? $clean['midh_team_photo_url'] : '';
        if (empty($photo_url) && !empty($_POST['midh_team_photo_url'])) {
            $photo_url = esc_url_raw($_POST['midh_team_photo_url']);
        }
        if (!empty($photo_url)) {
            update_post_meta($post_id, 'photo_url', $photo_url);
            $attachment_id = !empty($_POST['midh_team_photo_id']) ? absint($_POST['midh_team_photo_id']) : 0;
            if (!$attachment_id) {
                $attachment_id = attachment_url_to_postid($photo_url);
            }
            if ($attachment_id) {
                set_post_thumbnail($post_id, $attachment_id);
            }
        } elseif (isset($_POST['midh_team_photo_url']) && empty($_POST['midh_team_photo_url'])) {
            delete_post_meta($post_id, 'photo_url');
            delete_post_thumbnail($post_id);
        }

        if (isset($clean['midh_team_biography'])) {
            update_post_meta($post_id, 'biography', $clean['midh_team_biography']);
        }

        if (isset($clean['midh_team_email'])) {
            update_post_meta($post_id, 'email', $clean['midh_team_email']);
        }

        if (isset($clean['midh_team_linkedin'])) {
            update_post_meta($post_id, 'linkedin', $clean['midh_team_linkedin']);
        }

        if (isset($clean['midh_team_twitter'])) {
            update_post_meta($post_id, 'twitter', $clean['midh_team_twitter']);
        }

        if (isset($clean['menu_order'])) {
            remove_action('save_post_midh_team', array($this, 'save_midh_team_meta_box'));
            wp_update_post(array(
                'ID'         => $post_id,
                'menu_order' => $clean['menu_order'],
            ));
            add_action('save_post_midh_team', array($this, 'save_midh_team_meta_box'), 10, 2);
        }
    }

    public function custom_enter_title_placeholder($title, $post) {
        if (is_object($post)) {
            if ($post->post_type === 'midh_team') {
                return __('Nom & Prénoms du responsable (ex: Me Drissa Bamba)', 'midh-headless');
            } elseif ($post->post_type === 'midh_project') {
                return __('Titre officiel du projet ou programme de terrain', 'midh-headless');
            } elseif ($post->post_type === 'midh_document') {
                return __('Titre officiel du rapport ou document PDF', 'midh-headless');
            } elseif ($post->post_type === 'midh_slide') {
                return __('Titre de la diapositive (ex: Dialogue citoyen de terrain)', 'midh-headless');
            } elseif ($post->post_type === 'midh_gallery') {
                return __('Titre de la photo ou du reportage vidéo (ex: Cérémonie de remise des prix Droits Humains)', 'midh-headless');
            }
        }
        return $title;
    }

    public function disable_gutenberg_for_team($use_block_editor, $post_type) {
        if ($post_type === 'midh_team' || $post_type === 'midh_document' || $post_type === 'midh_slide' || $post_type === 'midh_gallery') {
            return false;
        }
        return $use_block_editor;
    }

    /**
     * 14. Modernisation de l'interface du Newsroom Studio (Articles & Publications)
     */
    public function customize_article_columns($columns) {
        global $typenow;
        if ($typenow !== 'post') {
            return $columns;
        }

        $new_columns = array();
        if (isset($columns['cb'])) {
            $new_columns['cb'] = $columns['cb'];
        }
        $new_columns['midh_thumbnail']     = __('Visuel', 'midh-headless');
        $new_columns['title']              = __('Article & Titre', 'midh-headless');
        if (isset($columns['categories'])) {
            $new_columns['categories']     = __('Rubriques', 'midh-headless');
        }
        $new_columns['midh_action_domain'] = __('Axe Thématique', 'midh-headless');
        $new_columns['midh_views']         = __('Vues', 'midh-headless');
        if (isset($columns['author'])) {
            $new_columns['author']         = __('Auteur', 'midh-headless');
        }
        if (isset($columns['date'])) {
            $new_columns['date']           = __('Date de publication', 'midh-headless');
        }

        return $new_columns;
    }

    public function sortable_article_columns($columns) {
        $columns['midh_views'] = 'midh_views';
        return $columns;
    }

    public function sort_articles_by_views($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        if ($query->get('orderby') === 'midh_views') {
            $query->set('meta_key', 'midh_post_views');
            $query->set('orderby', 'meta_value_num');
        }
    }

    public function render_article_custom_column($column, $post_id) {
        if ($column === 'midh_thumbnail') {
            if (has_post_thumbnail($post_id)) {
                $thumb_url = get_the_post_thumbnail_url($post_id, 'medium');
                echo '<div class="midh-table-thumb-wrap"><img src="' . esc_url($thumb_url) . '" alt="" class="midh-table-thumb" loading="lazy" /></div>';
            } else {
                echo '<div class="midh-table-thumb-wrap midh-table-thumb-empty"><span class="dashicons dashicons-format-image"></span></div>';
            }
        } elseif ($column === 'midh_views') {
            $views = (int) get_post_meta($post_id, 'midh_post_views', true);
            echo '<span class="midh-status-badge badge-primary" style="display:inline-flex;align-items:center;gap:5px;font-weight:700;background:rgba(11,56,39,0.08);color:#0B3827;padding:4px 8px;border-radius:6px;border:1px solid rgba(11,56,39,0.15);"><span class="dashicons dashicons-visibility" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span> ' . number_format_i18n($views) . '</span>';
        } elseif ($column === 'midh_action_domain') {
            $terms = get_the_terms($post_id, 'midh_domain');
            if (!empty($terms) && !is_wp_error($terms)) {
                $out = array();
                foreach ($terms as $term) {
                    $link = esc_url(add_query_arg(array('post_type' => 'post', 'midh_domain' => $term->slug), 'edit.php'));
                    $out[] = '<a href="' . $link . '" class="midh-domain-badge"><span class="midh-badge-dot"></span>' . esc_html($term->name) . '</a>';
                }
                echo implode(' ', $out);
            } else {
                echo '<span class="midh-empty-badge">—</span>';
            }
        }
    }

    public function customize_article_row_actions($actions, $post) {
        if ($post->post_type === 'post') {
            $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
            $preview_url = esc_url($frontend_base . '/actualites/' . $post->post_name);
            
            $actions['midh_nextjs_preview'] = '<a href="' . $preview_url . '" target="_blank" rel="noopener noreferrer" class="midh-row-action-nextjs"><span class="dashicons dashicons-external"></span> ' . __('Voir sur Next.js', 'midh-headless') . '</a>';
        }
        return $actions;
    }

    public function render_newsroom_header_banner() {
        global $pagenow, $typenow;
        if ($pagenow === 'edit.php' && $typenow === 'post') {
            $counts = wp_count_posts('post');
            $published = isset($counts->publish) ? intval($counts->publish) : 0;
            $drafts = isset($counts->draft) ? intval($counts->draft) : 0;
            $frontend_url = esc_url(rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/') . '/actualites');
            ?>
            <div class="midh-newsroom-banner">
                <div class="midh-newsroom-banner-left">
                    <div class="midh-newsroom-icon">
                        <span class="dashicons dashicons-media-document"></span>
                    </div>
                    <div class="midh-newsroom-info">
                        <div class="midh-newsroom-tag"><?php esc_html_e('Espace Rédaction & Médias', 'midh-headless'); ?></div>
                        <h2><?php esc_html_e('Newsroom Studio • Actualités & Plaidoyers MIDH', 'midh-headless'); ?></h2>
                        <p><?php esc_html_e('Gérez, illustrez et publiez vos alertes, enquêtes et communiqués officiels synchronisés en temps réel avec le portail public Next.js.', 'midh-headless'); ?></p>
                    </div>
                </div>
                <div class="midh-newsroom-banner-right">
                    <div class="midh-newsroom-kpis">
                        <div class="midh-newsroom-kpi">
                            <span class="midh-kpi-val"><?php echo esc_html($published); ?></span>
                            <span class="midh-kpi-lbl"><?php esc_html_e('En ligne', 'midh-headless'); ?></span>
                        </div>
                        <div class="midh-newsroom-kpi">
                            <span class="midh-kpi-val"><?php echo esc_html($drafts); ?></span>
                            <span class="midh-kpi-lbl"><?php esc_html_e('Brouillons', 'midh-headless'); ?></span>
                        </div>
                    </div>
                    <div class="midh-newsroom-actions">
                        <a href="<?php echo esc_url(admin_url('post-new.php')); ?>" class="midh-banner-btn midh-banner-btn-primary">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            <?php esc_html_e('Nouvel Article', 'midh-headless'); ?>
                        </a>
                        <a href="<?php echo $frontend_url; ?>" target="_blank" rel="noopener noreferrer" class="midh-banner-btn midh-banner-btn-secondary">
                            <span class="dashicons dashicons-external"></span>
                            <?php esc_html_e('Portail Actualités', 'midh-headless'); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }
    }

    /**
     * Injection CSS en ligne directe dans <head> pour garantir à 100% l'affichage sans cache
     */
    public function inject_articles_table_fix_css() {
        global $typenow;
        if ($typenow !== 'post') {
            return;
        }
        ?>
        <style id="midh-posts-table-emergency-fix">
            .wrap { max-width: 100% !important; margin: 20px 24px 40px 24px !important; }
            table.wp-list-table {
                width: 100% !important;
                table-layout: auto !important;
            }
            .wp-list-table th.column-cb,
            .wp-list-table td.column-cb {
                width: 40px !important;
                min-width: 40px !important;
                max-width: 40px !important;
                text-align: center !important;
                padding: 12px 4px !important;
            }
            .wp-list-table th.column-midh_thumbnail,
            .wp-list-table td.column-midh_thumbnail {
                width: 84px !important;
                min-width: 84px !important;
                max-width: 84px !important;
                text-align: center !important;
                padding: 10px 8px !important;
            }
            .wp-list-table th.column-title,
            .wp-list-table td.column-title {
                width: 35% !important;
                min-width: 280px !important;
                padding: 14px 18px !important;
            }
            .wp-list-table td.column-title .row-title {
                display: inline-block !important;
                font-size: 15px !important;
                font-weight: 700 !important;
                line-height: 1.45 !important;
                word-break: normal !important;
                word-wrap: break-word !important;
                overflow-wrap: break-word !important;
                white-space: normal !important;
                color: #0B3827 !important;
            }
            .wp-list-table td.column-title .row-actions {
                white-space: normal !important;
                margin-top: 6px !important;
            }
            .wp-list-table th.column-categories,
            .wp-list-table td.column-categories {
                width: 135px !important;
                min-width: 125px !important;
                white-space: nowrap !important;
            }
            .wp-list-table th.column-midh_action_domain,
            .wp-list-table td.column-midh_action_domain {
                width: 160px !important;
                min-width: 150px !important;
                white-space: nowrap !important;
            }
            .wp-list-table th.column-midh_views,
            .wp-list-table td.column-midh_views {
                width: 90px !important;
                min-width: 85px !important;
                text-align: center !important;
                white-space: nowrap !important;
            }
            .wp-list-table th.column-author,
            .wp-list-table td.column-author {
                width: 110px !important;
                min-width: 100px !important;
                white-space: nowrap !important;
            }
            .wp-list-table th.column-date,
            .wp-list-table td.column-date {
                width: 140px !important;
                min-width: 130px !important;
                white-space: nowrap !important;
            }
            .wp-list-table thead th,
            .wp-list-table tfoot th {
                white-space: nowrap !important;
                word-break: keep-all !important;
            }
            .wp-list-table th[class*="column-wpseo"],
            .wp-list-table td[class*="column-wpseo"] {
                display: none !important;
                width: 0 !important;
                padding: 0 !important;
            }
        </style>
        <?php
    }

    /**
     * 15. Gestion des Diapositives du Carrousel d'Accueil (midh_slide)
     */
    public function render_slide_meta_box($post) {
        wp_nonce_field('midh_slide_meta_save', 'midh_slide_nonce');
        $desc = get_post_meta($post->ID, '_midh_slide_desc', true) ?: '';
        $tag  = get_post_meta($post->ID, '_midh_slide_tag', true) ?: 'Présence active';
        $icon = get_post_meta($post->ID, '_midh_slide_icon', true) ?: 'diversity_3';
        ?>
        <div style="display: flex; flex-direction: column; gap: 16px; padding: 12px 0;">
            <div>
                <label for="midh_slide_desc" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                    <?php _e('Sous-titre / Description de la diapositive :', 'midh-headless'); ?>
                </label>
                <textarea name="midh_slide_desc" id="midh_slide_desc" rows="2" style="width: 100%; border-radius: 6px; border: 1px solid #c3d0c7;" placeholder="Ex: Sensibilisation civique et écoute des populations locales"><?php echo esc_textarea($desc); ?></textarea>
                <p class="description"><?php _e('Texte descriptif affiché sous le grand titre dans le badge flottant du carrousel.', 'midh-headless'); ?></p>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div>
                    <label for="midh_slide_tag" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        <?php _e('Badge / Statut affiché à droite :', 'midh-headless'); ?>
                    </label>
                    <input type="text" name="midh_slide_tag" id="midh_slide_tag" value="<?php echo esc_attr($tag); ?>" style="width: 100%; height: 38px; border-radius: 6px; border: 1px solid #c3d0c7;" placeholder="Ex: Présence active, Éducation civique, Défense & Conseil..." />
                </div>
                <div>
                    <label for="midh_slide_icon" style="display: block; font-weight: 600; margin-bottom: 6px; color: #0B3827;">
                        <?php _e('Icône Material Symbols :', 'midh-headless'); ?>
                    </label>
                    <select name="midh_slide_icon" id="midh_slide_icon" style="width: 100%; min-height: 40px; height: auto; padding: 6px 32px 6px 12px; line-height: 1.45; border-radius: 6px; border: 1px solid #c3d0c7;">
                        <option value="diversity_3" <?php selected($icon, 'diversity_3'); ?>>👥 diversity_3 (Communauté / Dialogue)</option>
                        <option value="school" <?php selected($icon, 'school'); ?>>🎓 school (Formation / Éducation)</option>
                        <option value="gavel" <?php selected($icon, 'gavel'); ?>>⚖️ gavel (Justice / Juridique)</option>
                        <option value="campaign" <?php selected($icon, 'campaign'); ?>>📢 campaign (Plaidoyer / Alerte)</option>
                        <option value="handshake" <?php selected($icon, 'handshake'); ?>>🤝 handshake (Partenariat / Paix)</option>
                        <option value="security" <?php selected($icon, 'security'); ?>>🛡️ security (Protection des droits)</option>
                    </select>
                </div>
            </div>
            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 12px 16px; color: #166534; font-size: 13px;">
                💡 <strong>Image de la diapositive :</strong> Définissez la photo dans le bloc <strong>« Image mise en avant »</strong> à droite. Elle sera automatiquement optimisée au format WebP et affichée dans le carrousel Next.js.
            </div>
        </div>
        <?php
    }

    public function save_midh_slide_meta_box($post_id, $post) {
        if (!isset($_POST['midh_slide_nonce'])) {
            return;
        }

        $schema = array(
            'midh_slide_nonce' => array('type' => 'string', 'max_length' => 128),
            'midh_slide_desc'  => array('type' => 'string', 'max_length' => 500),
            'midh_slide_tag'   => array('type' => 'string', 'max_length' => 80),
            'midh_slide_icon'  => array('type' => 'string', 'max_length' => 60),
            'menu_order'       => array('type' => 'int', 'min' => 0),
        );
        $clean = self::validate_request_payload($_POST, $schema);

        $nonce = isset($clean['midh_slide_nonce']) ? $clean['midh_slide_nonce'] : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'midh_slide_meta_save')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($clean['midh_slide_desc'])) {
            update_post_meta($post_id, '_midh_slide_desc', $clean['midh_slide_desc']);
        }
        if (isset($clean['midh_slide_tag'])) {
            update_post_meta($post_id, '_midh_slide_tag', $clean['midh_slide_tag']);
        }
        if (isset($clean['midh_slide_icon'])) {
            update_post_meta($post_id, '_midh_slide_icon', $clean['midh_slide_icon']);
        }
    }

    public function customize_slide_columns($columns) {
        $new_columns = array();
        if (isset($columns['cb'])) {
            $new_columns['cb'] = $columns['cb'];
        }
        $new_columns['midh_thumbnail']   = __('Visuel', 'midh-headless');
        $new_columns['title']            = __('Titre de la diapositive', 'midh-headless');
        $new_columns['midh_slide_desc']  = __('Sous-titre / Description', 'midh-headless');
        $new_columns['midh_slide_tag']   = __('Badge / Statut', 'midh-headless');
        $new_columns['midh_slide_order'] = __('Ordre', 'midh-headless');
        if (isset($columns['date'])) {
            $new_columns['date']         = __('Date', 'midh-headless');
        }
        return $new_columns;
    }

    public function render_slide_custom_column($column, $post_id) {
        if ($column === 'midh_thumbnail') {
            if (has_post_thumbnail($post_id)) {
                $thumb_url = get_the_post_thumbnail_url($post_id, 'medium');
                echo '<div class="midh-table-thumb-wrap"><img src="' . esc_url($thumb_url) . '" alt="" class="midh-table-thumb" loading="lazy" /></div>';
            } else {
                echo '<div class="midh-table-thumb-wrap midh-table-thumb-empty"><span class="dashicons dashicons-format-image"></span></div>';
            }
        } elseif ($column === 'midh_slide_desc') {
            $desc = get_post_meta($post_id, '_midh_slide_desc', true);
            echo esc_html($desc ?: '—');
        } elseif ($column === 'midh_slide_tag') {
            $tag = get_post_meta($post_id, '_midh_slide_tag', true);
            if ($tag) {
                echo '<span class="midh-domain-badge"><span class="midh-badge-dot"></span>' . esc_html($tag) . '</span>';
            } else {
                echo '—';
            }
        } elseif ($column === 'midh_slide_order') {
            echo intval(get_post_field('menu_order', $post_id));
        }
    }

    public function get_slides_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_slide',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
        ));

        $slides = array();
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                $img_url = get_the_post_thumbnail_url($id, 'full') ?: '';

                $slides[] = array(
                    'id'    => $id,
                    'title' => get_the_title(),
                    'desc'  => get_post_meta($id, '_midh_slide_desc', true) ?: '',
                    'tag'   => get_post_meta($id, '_midh_slide_tag', true) ?: 'Présence active',
                    'icon'  => get_post_meta($id, '_midh_slide_icon', true) ?: 'diversity_3',
                    'image' => $img_url,
                    'alt'   => get_the_title() . ' - MIDH Côte d\'Ivoire',
                    'order' => intval(get_post_field('menu_order', $id)),
                );
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response($slides, 200);
    }

    public function get_documents_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_document',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $documents = array();
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                $file_url = get_post_meta($id, 'file_url', true) ?: '';
                $file_size = get_post_meta($id, 'file_size', true) ?: 'PDF';
                $file_format = get_post_meta($id, 'file_format', true) ?: 'PDF';
                $category = get_post_meta($id, 'category', true) ?: 'rapport_annuel';
                $category_label = get_post_meta($id, 'category_label', true);
                if (!$category_label) {
                    $cat_labels = array(
                        'rapport_annuel' => 'Rapport annuel',
                        'declaration'    => 'Déclaration officielle',
                        'guide'          => 'Guide & Manuel',
                        'etude'          => 'Étude thématique',
                    );
                    $category_label = isset($cat_labels[$category]) ? $cat_labels[$category] : 'Document officiel';
                }
                $pub_date = get_post_meta($id, 'publication_date', true) ?: get_the_date('F Y');

                $documents[] = array(
                    'id'              => $id,
                    'title'           => get_the_title(),
                    'slug'            => get_post_field('post_name', $id),
                    'excerpt'         => get_the_excerpt() ?: wp_trim_words(strip_shortcodes(get_the_content()), 30, '...'),
                    'fileUrl'         => $file_url,
                    'fileSize'        => $file_size,
                    'fileFormat'      => $file_format,
                    'category'        => $category,
                    'categoryLabel'   => $category_label,
                    'publicationDate' => $pub_date,
                );
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response($documents, 200);
    }

    /**
     * =========================================================================
     * GESTION DE LA GALERIE PHOTO & VIDÉO MIDH (MÉDIATHÈQUE ET CARROUSEL ACCUEIL)
     * =========================================================================
     */
    public function render_gallery_meta_box($post) {
        wp_nonce_field('midh_gallery_meta_save', 'midh_gallery_nonce');

        $media_type     = get_post_meta($post->ID, 'media_type', true) ?: 'photo';
        $media_url      = get_post_meta($post->ID, 'media_url', true) ?: '';
        if (!$media_url && has_post_thumbnail($post->ID)) {
            $media_url = get_the_post_thumbnail_url($post->ID, 'full');
        }
        $video_url      = get_post_meta($post->ID, 'video_url', true) ?: '';
        $video_embed    = get_post_meta($post->ID, 'video_embed', true) ?: '';
        $video_duration = get_post_meta($post->ID, 'video_duration', true) ?: '';
        $video_source   = get_post_meta($post->ID, 'video_source', true) ?: 'YouTube';
        $category_name  = get_post_meta($post->ID, 'category_name', true) ?: 'Formations & Renforcement';
        $location       = get_post_meta($post->ID, 'location', true) ?: 'Abidjan, Côte d\'Ivoire';
        $event_date     = get_post_meta($post->ID, 'event_date', true) ?: date_i18n('F Y');
        $show_on_home   = get_post_meta($post->ID, 'show_on_home', true);
        if ($show_on_home === '') {
            $show_on_home = '1';
        }
        $description    = get_post_meta($post->ID, 'description', true) ?: '';

        ?>
        <style>
            .midh-gal-app { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
            .midh-type-selector { display: flex; gap: 14px; margin-bottom: 20px; }
            .midh-type-card {
                flex: 1; border: 2px solid #cbd5e1; border-radius: 10px; padding: 14px 18px;
                cursor: pointer; transition: all 0.2s ease; background: #ffffff;
                display: flex; align-items: center; gap: 12px;
            }
            .midh-type-card:hover { border-color: #006b1f; background: #f8faf9; }
            .midh-type-card.active { border-color: #006b1f; background: #eef7f0; box-shadow: 0 0 0 1px #006b1f; }
            .midh-type-card input[type="radio"] { margin: 0; }
            .midh-gal-panel { display: none; margin-bottom: 20px; }
            .midh-gal-panel.active { display: block; }
            .midh-upload-zone {
                background: #f8fafc; border: 2px dashed #94a3b8; border-radius: 12px;
                padding: 24px; text-align: center; margin-bottom: 16px;
            }
            .midh-preview-img {
                max-width: 100%; max-height: 240px; border-radius: 8px; border: 2px solid #006b1f;
                margin-top: 14px; display: inline-block; object-fit: cover; box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            }
            .midh-gal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
            .midh-gal-label { display: block; font-weight: 700; color: #0B3827; font-size: 13px; margin-bottom: 6px; }
            .midh-gal-input, .midh-gal-select, .midh-gal-textarea {
                width: 100%; border-radius: 6px; border: 1px solid #cbd5e1; padding: 0 12px;
                font-size: 14px; box-sizing: border-box; height: 40px;
            }
            .midh-gal-textarea { height: auto; padding: 10px 12px; resize: vertical; }
            .midh-home-toggle {
                background: #f6faf5; border-left: 4px solid #006b1f; padding: 14px 18px;
                border-radius: 6px; margin-top: 18px; display: flex; align-items: flex-start; gap: 12px;
            }
            .midh-home-toggle input[type="checkbox"] { margin-top: 3px; transform: scale(1.2); }
        </style>

        <div class="midh-gal-app">
            <!-- Sélecteur de type de média -->
            <label class="midh-gal-label" style="font-size: 14px; margin-bottom: 8px;">1. Quel type de média souhaitez-vous ajouter ?</label>
            <div class="midh-type-selector">
                <label class="midh-type-card <?php echo $media_type === 'photo' ? 'active' : ''; ?>" id="card_type_photo">
                    <input type="radio" name="midh_media_type" value="photo" <?php checked($media_type, 'photo'); ?> />
                    <div>
                        <div style="font-weight: 700; font-size: 15px; color: #0B3827;">📷 Photo Haute Définition</div>
                        <div style="font-size: 12px; color: #64748b;">Image terrain, séminaire ou formation depuis la médiathèque</div>
                    </div>
                </label>
                <label class="midh-type-card <?php echo $media_type === 'video' ? 'active' : ''; ?>" id="card_type_video">
                    <input type="radio" name="midh_media_type" value="video" <?php checked($media_type, 'video'); ?> />
                    <div>
                        <div style="font-weight: 700; font-size: 15px; color: #0B3827;">🎥 Reportage Vidéo Externe</div>
                        <div style="font-size: 12px; color: #64748b;">Lien YouTube / Facebook ou code d'intégration iframe</div>
                    </div>
                </label>
            </div>

            <!-- Panel Photo -->
            <div id="panel_photo" class="midh-gal-panel <?php echo $media_type === 'photo' ? 'active' : ''; ?>">
                <div class="midh-upload-zone">
                    <div style="font-size: 36px; margin-bottom: 6px;">📸</div>
                    <h4 style="margin: 0 0 6px 0; color: #0B3827; font-size: 15px; font-weight: 700;">Photo Officielle du Média</h4>
                    <p style="margin: 0 0 14px 0; font-size: 13px; color: #64748b;">
                        Téléversez votre cliché ou sélectionnez une photo existante dans la médiathèque WordPress.<br />
                        Elle sera automatiquement convertie au format WebP ultra-rapide.
                    </p>

                    <div>
                        <button type="button" id="midh_gal_upload_btn" class="button button-primary" style="background: #006b1f; border-color: #005217; padding: 6px 20px; font-weight: 600;">
                            <?php echo $media_url ? '📷 Remplacer la photo' : '📷 Choisir depuis la médiathèque'; ?>
                        </button>
                        <button type="button" id="midh_gal_remove_btn" class="button" style="<?php echo $media_url ? '' : 'display:none;'; ?> color: #b32d2e; border-color: #e0a3a3; margin-left: 8px;">
                            Supprimer la photo
                        </button>
                    </div>

                    <input type="hidden" name="midh_media_url" id="midh_media_url" value="<?php echo esc_url($media_url); ?>" />
                    <input type="hidden" name="midh_media_id" id="midh_media_id" value="<?php echo esc_attr(get_post_thumbnail_id($post->ID) ?: ''); ?>" />
                    <div id="midh_gal_preview_wrap">
                        <?php if ($media_url): ?>
                            <img src="<?php echo esc_url($media_url); ?>" id="midh_gal_preview_img" class="midh-preview-img" alt="Aperçu du média" />
                        <?php else: ?>
                            <img src="" id="midh_gal_preview_img" class="midh-preview-img" style="display: none;" alt="Aperçu" />
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Panel Vidéo -->
            <div id="panel_video" class="midh-gal-panel <?php echo $media_type === 'video' ? 'active' : ''; ?>">
                <div style="background: linear-gradient(135deg, #fef2f2 0%, #fff1f2 100%); border: 2px solid #ef4444; border-radius: 12px; padding: 22px; margin-bottom: 20px; box-shadow: 0 4px 12px rgba(239,68,68,0.06);">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px; color: #991b1b; font-weight: 800; font-size: 15px;">
                        <span style="font-size: 22px;">▶️</span>
                        <span>Lien de la Vidéo YouTube / Reportage officiel</span>
                    </div>

                    <div style="margin-bottom: 16px;">
                        <label for="midh_video_url" class="midh-gal-label" style="font-size: 14px; color: #991b1b;">
                            Collez ici l'adresse web de votre vidéo YouTube (ex: https://www.youtube.com/watch?v=... ou https://youtu.be/...) :
                        </label>
                        <input type="url" name="midh_video_url" id="midh_video_url" value="<?php echo esc_url($video_url); ?>" class="midh-gal-input" style="height: 44px; font-size: 15px; border: 2px solid #ef4444; font-weight: 600;" placeholder="https://www.youtube.com/watch?v=dQw4w9WgXcQ" />
                        <p style="font-size: 12px; color: #64748b; margin: 6px 0 0 0;">
                            ✨ Le lecteur vidéo et la vignette de couverture haute définition seront générés automatiquement sur le site.
                        </p>
                    </div>

                    <!-- Aperçu automatique YouTube -->
                    <?php
                    $yt_id_preview = '';
                    if (!empty($video_url) && preg_match('/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|(?:embed|v)\/))([\w-]{11})/', $video_url, $m)) {
                        $yt_id_preview = $m[1];
                    }
                    ?>
                    <div id="midh_yt_preview_box" style="<?php echo empty($yt_id_preview) ? 'display:none;' : ''; ?> background: #ffffff; border-radius: 10px; padding: 14px; border: 1px solid #fca5a5; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                            <img id="midh_yt_thumb_img" src="<?php echo !empty($yt_id_preview) ? 'https://img.youtube.com/vi/' . esc_attr($yt_id_preview) . '/hqdefault.jpg' : ''; ?>" style="width: 160px; height: 90px; object-fit: cover; border-radius: 8px; border: 2px solid #ef4444;" alt="Vignette YouTube" />
                            <div>
                                <span style="display: inline-block; background: #fee2e2; color: #991b1b; font-weight: 700; font-size: 11px; padding: 3px 8px; border-radius: 4px; margin-bottom: 4px;">
                                    ✅ Vidéo YouTube reconnue
                                </span>
                                <div style="font-size: 13px; font-weight: 600; color: #1e293b;">
                                    Identifiant YouTube : <code id="midh_yt_id_code"><?php echo esc_html($yt_id_preview); ?></code>
                                </div>
                                <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                                    Cette vidéo s'ouvrira en plein écran avec le lecteur officiel YouTube sur la page Médiathèque.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 14px;">
                        <div>
                            <label for="midh_video_duration" class="midh-gal-label">Durée de la vidéo (ex: 12:45) :</label>
                            <input type="text" name="midh_video_duration" id="midh_video_duration" value="<?php echo esc_attr($video_duration); ?>" class="midh-gal-input" placeholder="ex: 12:45 ou 08:20" />
                        </div>
                        <div>
                            <label for="midh_video_source" class="midh-gal-label">Chaîne / Diffuseur (Badge affiché) :</label>
                            <input type="text" name="midh_video_source" id="midh_video_source" value="<?php echo esc_attr($video_source); ?>" class="midh-gal-input" placeholder="ex: YouTube, RTI 1, MIDH TV..." />
                        </div>
                    </div>

                    <div>
                        <label for="midh_video_embed" class="midh-gal-label">Optionnel : Code d'intégration iframe alternatif (RTI, Facebook, etc.) :</label>
                        <textarea name="midh_video_embed" id="midh_video_embed" rows="2" class="midh-gal-textarea" placeholder="&lt;iframe src=&quot;https://...&quot;&gt;&lt;/iframe&gt;"><?php echo esc_textarea($video_embed); ?></textarea>
                    </div>
                </div>
            </div>

            <!-- Métadonnées Communes -->
            <div style="border-top: 1px solid #e2e8f0; padding-top: 20px;">
                <label class="midh-gal-label" style="font-size: 14px; margin-bottom: 12px;">2. Informations contextuelles &amp; Localisation</label>
                
                <div class="midh-gal-grid">
                    <div>
                        <label for="midh_category_name" class="midh-gal-label">Catégorie thématique de l'action :</label>
                        <select name="midh_category_name" id="midh_category_name" class="midh-gal-select">
                            <option value="Formations & Renforcement" <?php selected($category_name, 'Formations & Renforcement'); ?>>🎓 Formations &amp; Renforcement des capacités</option>
                            <option value="Éducation civique & Dialogue" <?php selected($category_name, 'Éducation civique & Dialogue'); ?>>🗣️ Éducation civique &amp; Dialogue citoyen</option>
                            <option value="Missions terrain & Monitoring" <?php selected($category_name, 'Missions terrain & Monitoring'); ?>>🌍 Missions terrain &amp; Monitoring</option>
                            <option value="Plaidoyer & Sommets" <?php selected($category_name, 'Plaidoyer & Sommets'); ?>>⚖️ Plaidoyer &amp; Sommets institutionnels</option>
                            <option value="Conférences & Presse" <?php selected($category_name, 'Conférences & Presse'); ?>>📢 Conférences de presse &amp; Médias</option>
                            <option value="Cérémonies & Distinction" <?php selected($category_name, 'Cérémonies & Distinction'); ?>>🏆 Cérémonies &amp; Distinctions</option>
                        </select>
                    </div>

                    <div>
                        <label for="midh_location" class="midh-gal-label">Lieu géographique de l'événement :</label>
                        <input type="text" name="midh_location" id="midh_location" value="<?php echo esc_attr($location); ?>" class="midh-gal-input" placeholder="ex: Bouaké, Woroba, Abidjan..." />
                    </div>

                    <div>
                        <label for="midh_event_date" class="midh-gal-label">Date ou période de l'action :</label>
                        <input type="text" name="midh_event_date" id="midh_event_date" value="<?php echo esc_attr($event_date); ?>" class="midh-gal-input" placeholder="ex: Mars 2026 ou 12 Octobre 2026" />
                    </div>

                    <div>
                        <label for="menu_order" class="midh-gal-label">Ordre d'affichage (optionnel) :</label>
                        <input type="number" name="menu_order" id="menu_order" value="<?php echo esc_attr($post->menu_order); ?>" class="midh-gal-input" min="0" placeholder="0 = premier, 1, 2..." />
                    </div>
                </div>

                <div style="margin-top: 16px;">
                    <label for="midh_description" class="midh-gal-label">Description courte / Légende du média :</label>
                    <textarea name="midh_description" id="midh_description" rows="2" class="midh-gal-textarea" placeholder="ex: Renforcement des capacités opérationnelles des officiers de police judiciaire sur le respect des droits des personnes gardées à vue."><?php echo esc_textarea($description); ?></textarea>
                </div>

                <!-- Case à cocher : Afficher sur l'accueil (Carousel carte) -->
                <div class="midh-home-toggle">
                    <input type="checkbox" name="midh_show_on_home" id="midh_show_on_home" value="1" <?php checked($show_on_home, '1'); ?> />
                    <div>
                        <label for="midh_show_on_home" style="font-weight: 700; color: #0B3827; cursor: pointer; font-size: 14px;">
                            ⭐ Afficher dans le carrousel photo de la page d'accueil (en remplacement de la carte)
                        </label>
                        <div style="font-size: 12px; color: #475569; margin-top: 2px;">
                            Si cette case est cochée, la photo défilera automatiquement dans le grand carrousel de la section terrain sur la page d'accueil de <strong>midh-ci.org</strong>.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            // Bascule Photo / Vidéo
            $('input[name="midh_media_type"]').on('change', function() {
                var val = $(this).val();
                $('.midh-type-card').removeClass('active');
                if (val === 'photo') {
                    $('#card_type_photo').addClass('active');
                    $('#panel_photo').addClass('active');
                    $('#panel_video').removeClass('active');
                } else {
                    $('#card_type_video').addClass('active');
                    $('#panel_video').addClass('active');
                    $('#panel_photo').removeClass('active');
                }
            });

            // Uploader Media WordPress
            var galUploader;
            $('#midh_gal_upload_btn').on('click', function(e) {
                e.preventDefault();
                if (typeof wp === 'undefined' || !wp.media) {
                    alert('La médiathèque est en cours de chargement. Rechargez la page (Ctrl+F5) puis réessayez.');
                    return;
                }
                if (galUploader) {
                    galUploader.open();
                    return;
                }
                galUploader = wp.media({
                    title: 'Sélectionner la photo officielle de l\'action',
                    button: { text: 'Insérer cette photo' },
                    multiple: false,
                    library: { type: 'image' }
                });
                galUploader.on('select', function() {
                    var attachment = galUploader.state().get('selection').first().toJSON();
                    var url = attachment.url || (attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : '');
                    $('#midh_media_url').val(url);
                    $('#midh_media_id').val(attachment.id || '');
                    $('#midh_gal_preview_img').attr('src', url).show();
                    $('#midh_gal_remove_btn').show();
                    $('#midh_gal_upload_btn').html('📷 Remplacer la photo');

                    // Auto-titre si vide
                    var titleInput = $('#title');
                    if (titleInput.length && !titleInput.val().trim() && attachment.title) {
                        titleInput.val(attachment.title);
                    }
                });
                galUploader.open();
            });

            $('#midh_gal_remove_btn').on('click', function(e) {
                e.preventDefault();
                $('#midh_media_url').val('');
                $('#midh_media_id').val('');
                $('#midh_gal_preview_img').attr('src', '').hide();
                $(this).hide();
                $('#midh_gal_upload_btn').html('📷 Choisir depuis la médiathèque');
            });

            // Détection en direct et prévisualisation instantanée de l'ID YouTube
            function checkYouTubeUrl(url) {
                if (!url) {
                    $('#midh_yt_preview_box').slideUp(200);
                    return;
                }
                var match = url.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|(?:embed|v)\/))([\w-]{11})/);
                if (match && match[1]) {
                    var ytid = match[1];
                    $('#midh_yt_thumb_img').attr('src', 'https://img.youtube.com/vi/' + ytid + '/hqdefault.jpg');
                    $('#midh_yt_id_code').text(ytid);
                    $('#midh_yt_preview_box').slideDown(200);
                    if (!$('#midh_video_source').val()) {
                        $('#midh_video_source').val('YouTube');
                    }
                    if (!$('#midh_media_url').val()) {
                        $('#midh_media_url').val('https://img.youtube.com/vi/' + ytid + '/maxresdefault.jpg');
                    }
                } else {
                    $('#midh_yt_preview_box').slideUp(200);
                }
            }

            $('#midh_video_url').on('input change paste', function() {
                var self = this;
                setTimeout(function() {
                    checkYouTubeUrl($(self).val().trim());
                }, 80);
            });
        });
        </script>
        <?php
    }

    public function save_midh_gallery_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $nonce = isset($_POST['midh_gallery_nonce']) ? sanitize_text_field($_POST['midh_gallery_nonce']) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'midh_gallery_meta_save')) {
            return;
        }

        $media_type = isset($_POST['midh_media_type']) && in_array($_POST['midh_media_type'], array('photo', 'video'), true)
            ? $_POST['midh_media_type'] : 'photo';
        update_post_meta($post_id, 'media_type', $media_type);

        $media_url = isset($_POST['midh_media_url']) ? esc_url_raw(wp_unslash($_POST['midh_media_url'])) : '';

        if ($media_type === 'video') {
            $video_url = isset($_POST['midh_video_url']) ? esc_url_raw(wp_unslash($_POST['midh_video_url'])) : '';
            update_post_meta($post_id, 'video_url', $video_url);

            if (!empty($video_url) && preg_match('/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|(?:embed|v)\/))([\w-]{11})/', $video_url, $matches)) {
                $ytid = $matches[1];
                update_post_meta($post_id, 'youtube_id', $ytid);
                if (empty($media_url)) {
                    $media_url = 'https://img.youtube.com/vi/' . $ytid . '/maxresdefault.jpg';
                }
            }
        }

        $media_id = isset($_POST['midh_media_id']) ? absint($_POST['midh_media_id']) : 0;

        if (!empty($media_url)) {
            update_post_meta($post_id, 'media_url', $media_url);
            if ($media_id > 0) {
                set_post_thumbnail($post_id, $media_id);
            } elseif (!has_post_thumbnail($post_id)) {
                $attach_id = attachment_url_to_postid($media_url);
                if ($attach_id) {
                    set_post_thumbnail($post_id, $attach_id);
                }
            }
        } elseif (isset($_POST['midh_media_url']) && empty($_POST['midh_media_url']) && $media_type === 'photo') {
            delete_post_meta($post_id, 'media_url');
            delete_post_thumbnail($post_id);
        }

        if (isset($_POST['midh_video_embed'])) {
            // Autoriser les balises iframe sécurisées
            $allowed_html = array(
                'iframe' => array(
                    'src'             => true,
                    'width'           => true,
                    'height'          => true,
                    'frameborder'     => true,
                    'allowfullscreen' => true,
                    'title'           => true,
                    'allow'           => true,
                    'referrerpolicy'  => true,
                ),
            );
            update_post_meta($post_id, 'video_embed', wp_kses(wp_unslash($_POST['midh_video_embed']), $allowed_html));
        }

        if (isset($_POST['midh_video_duration'])) {
            update_post_meta($post_id, 'video_duration', sanitize_text_field(wp_unslash($_POST['midh_video_duration'])));
        }

        if (isset($_POST['midh_video_source'])) {
            update_post_meta($post_id, 'video_source', sanitize_text_field(wp_unslash($_POST['midh_video_source'])));
        }

        if (isset($_POST['midh_category_name'])) {
            update_post_meta($post_id, 'category_name', sanitize_text_field(wp_unslash($_POST['midh_category_name'])));
        }

        if (isset($_POST['midh_location'])) {
            update_post_meta($post_id, 'location', sanitize_text_field(wp_unslash($_POST['midh_location'])));
        }

        if (isset($_POST['midh_event_date'])) {
            update_post_meta($post_id, 'event_date', sanitize_text_field(wp_unslash($_POST['midh_event_date'])));
        }

        $show_on_home = !empty($_POST['midh_show_on_home']) ? '1' : '0';
        update_post_meta($post_id, 'show_on_home', $show_on_home);

        if (isset($_POST['midh_description'])) {
            update_post_meta($post_id, 'description', sanitize_textarea_field(wp_unslash($_POST['midh_description'])));
        }
    }

    public function customize_gallery_columns($columns) {
        $new = array();
        if (isset($columns['cb'])) {
            $new['cb'] = $columns['cb'];
        }
        $new['midh_thumb']      = __('Visuel', 'midh-headless');
        $new['title']           = __('Titre du média', 'midh-headless');
        $new['midh_type']       = __('Format', 'midh-headless');
        $new['midh_category']   = __('Catégorie', 'midh-headless');
        $new['midh_location']   = __('Lieu & Date', 'midh-headless');
        $new['midh_home']       = __('Accueil ?', 'midh-headless');
        if (isset($columns['date'])) {
            $new['date']        = __('Date', 'midh-headless');
        }
        return $new;
    }

    public function render_gallery_custom_column($column, $post_id) {
        if ($column === 'midh_thumb') {
            $media_url = get_post_meta($post_id, 'media_url', true);
            if (!$media_url && has_post_thumbnail($post_id)) {
                $media_url = get_the_post_thumbnail_url($post_id, 'medium');
            }
            if ($media_url) {
                echo '<div class="midh-table-thumb-wrap"><img src="' . esc_url($media_url) . '" alt="" class="midh-table-thumb" loading="lazy" /></div>';
            } else {
                $type = get_post_meta($post_id, 'media_type', true);
                $icon = $type === 'video' ? 'dashicons-video-alt3' : 'dashicons-format-image';
                echo '<div class="midh-table-thumb-wrap midh-table-thumb-empty"><span class="dashicons ' . esc_attr($icon) . '"></span></div>';
            }
        } elseif ($column === 'midh_type') {
            $type = get_post_meta($post_id, 'media_type', true) ?: 'photo';
            if ($type === 'video') {
                $source = get_post_meta($post_id, 'video_source', true) ?: 'Vidéo';
                echo '<span class="midh-domain-badge" style="background: #fef2f2; color: #991b1b; border: 1px solid #fecaca;">🎥 ' . esc_html($source) . '</span>';
            } else {
                echo '<span class="midh-domain-badge" style="background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0;">📷 Photo HD</span>';
            }
        } elseif ($column === 'midh_category') {
            $cat = get_post_meta($post_id, 'category_name', true);
            echo esc_html($cat ?: '—');
        } elseif ($column === 'midh_location') {
            $loc = get_post_meta($post_id, 'location', true);
            $dt  = get_post_meta($post_id, 'event_date', true);
            echo '<strong>' . esc_html($loc ?: '—') . '</strong><br /><span style="font-size: 11px; color: #64748b;">' . esc_html($dt ?: '') . '</span>';
        } elseif ($column === 'midh_home') {
            $home = get_post_meta($post_id, 'show_on_home', true);
            if ($home === '1') {
                echo '<span style="color: #16a34a; font-weight: 700; font-size: 13px;">🟢 Oui</span>';
            } else {
                echo '<span style="color: #94a3b8; font-size: 13px;">⚪ Non</span>';
            }
        }
    }

    /**
     * Bannière d'administration et Initialisation en 1 clic de la Galerie
     */
    public function render_gallery_admin_notice() {
        global $typenow, $pagenow;
        if ($typenow === 'midh_gallery' && $pagenow === 'edit.php') {
            if (isset($_GET['seeded']) && $_GET['seeded'] === '1') {
                echo '<div class="notice notice-success is-dismissible" style="padding: 14px 18px; border-left-color: #16a34a; background: #f0fdf4; border-radius: 8px; margin: 15px 0;">
                    <p style="margin: 0; font-weight: 700; color: #166534; font-size: 14px;">
                        ✅ Les 8 photos institutionnelles officielles du MIDH ont été importées avec succès dans la Galerie ! Vous pouvez désormais les modifier, changer leurs photos ou ajouter de nouvelles photos et vidéos.
                    </p>
                </div>';
            }

            $count_obj = wp_count_posts('midh_gallery');
            $count = isset($count_obj->publish) ? (int) $count_obj->publish : 0;
            if ($count === 0) {
                $nonce_url = wp_nonce_url(admin_url('admin-post.php?action=midh_seed_gallery'), 'midh_seed_gallery_nonce');
                echo '<div class="notice notice-info" style="padding: 16px 20px; border-left: 5px solid #0B3827; background: #f8fafc; border-radius: 8px; margin: 15px 0; box-shadow: 0 1px 4px rgba(0,0,0,0.06);">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
                        <div>
                            <h3 style="margin: 0 0 6px 0; color: #0B3827; font-size: 16px; font-weight: 800;">
                                📸 Galerie Photo &amp; Vidéo MIDH — Initialisation rapide
                            </h3>
                            <p style="margin: 0; font-size: 13px; color: #475569; max-width: 720px; line-height: 1.5;">
                                Aucune publication n\'est encore enregistrée dans cette section. Cliquez sur le bouton ci-contre pour importer instantanément les <strong>8 photos institutionnelles officielles du MIDH</strong>. Elles apparaîtront directement ici pour être gérées, modifiées ou complétées par les administrateurs.
                            </p>
                        </div>
                        <a href="' . esc_url($nonce_url) . '" class="button button-primary" style="background: #0B3827; border-color: #0B3827; font-weight: 700; height: 38px; line-height: 36px; padding: 0 18px; border-radius: 8px; font-size: 13px; box-shadow: 0 2px 6px rgba(11,56,39,0.25);">
                            🚀 Initialiser les 8 photos officielles du MIDH
                        </a>
                    </div>
                </div>';
            }
        }
    }

    /**
     * Traitement de l'import des 8 photos officielles et reportages vidéo du MIDH
     */
    public function maybe_auto_seed_gallery() {
        if (!is_admin() || !current_user_can('edit_posts')) {
            return;
        }
        global $pagenow;
        if ($pagenow === 'edit.php' && isset($_GET['post_type']) && $_GET['post_type'] === 'midh_gallery' && !isset($_GET['seeded'])) {
            $count_obj = wp_count_posts('midh_gallery');
            $count = isset($count_obj->publish) ? (int) $count_obj->publish : 0;
            if ($count === 0 && !get_option('midh_gallery_auto_seeded_v17')) {
                $this->execute_gallery_seed();
                update_option('midh_gallery_auto_seeded_v17', 1);
                wp_safe_redirect(admin_url('edit.php?post_type=midh_gallery&seeded=1'));
                exit;
            }
        }
    }

    public function handle_seed_gallery_photos() {
        if (!current_user_can('edit_posts')) {
            wp_die(__('Action non autorisée.', 'midh-headless'));
        }
        check_admin_referer('midh_seed_gallery_nonce');
        $this->execute_gallery_seed();
        update_option('midh_gallery_auto_seeded_v17', 1);
        wp_safe_redirect(admin_url('edit.php?post_type=midh_gallery&seeded=1'));
        exit;
    }

    public function execute_gallery_seed() {
        $initial_photos = array(
            array(
                'title'       => "Session de travail et de concertation avec les forces de l'ordre",
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-14-at-15.06.42.webp',
                'category'    => 'Formations & Renforcement',
                'location'    => 'Abidjan, Côte d’Ivoire',
                'date'        => '14 Octobre 2026',
                'description' => "Atelier d'échange et de sensibilisation mutuelle entre les juristes du MIDH et les représentants de la gendarmerie et de la police nationale sur les garanties légales de garde à vue.",
            ),
            array(
                'title'       => 'Dialogue institutionnel avec les partenaires techniques et financiers',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-14-at-15.06.38-1.webp',
                'category'    => 'Plaidoyer & Sommets',
                'location'    => 'Siège du MIDH, Cocody',
                'date'        => '12 Octobre 2026',
                'description' => "Rencontre de cadrage stratégique avec les délégations internationales pour le suivi des programmes de consolidation de la justice de proximité en Côte d’Ivoire.",
            ),
            array(
                'title'       => 'Formation citoyenne et renforcement des capacités communautaires',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/Vue-de-la-salle.webp',
                'category'    => 'Éducation civique & Dialogue',
                'location'    => 'Bouaké, Région du Gbêkê',
                'date'        => '08 Octobre 2026',
                'description' => "Vue d'ensemble de la salle lors de la session de vulgarisation des instruments juridiques de protection contre les violations des droits humains.",
            ),
            array(
                'title'       => 'Mission de veille et plaidoyer du Chargé de Programmes',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/Image-charge-de-programme-MIDH.webp',
                'category'    => 'Plaidoyer & Sommets',
                'location'    => 'Abidjan, Plateau',
                'date'        => '28 Septembre 2026',
                'description' => "Intervention du pôle programmes lors d'une table ronde sur la protection des défenseurs des droits humains et le droit d'accès universel à la justice.",
            ),
            array(
                'title'       => 'Observation et monitoring de terrain dans le Woroba',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/Image-agent-de-monitoring-woroba.webp',
                'category'    => 'Missions terrain & Monitoring',
                'location'    => 'Séguéla, District du Woroba',
                'date'        => '15 Septembre 2026',
                'description' => "Déploiement des observateurs du MIDH pour la collecte rigoureuse des données factuelles sur les libertés publiques et la paix communautaire.",
            ),
            array(
                'title'       => 'Assemblée générale et photo institutionnelle du MIDH',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/Photo-de-famille-2.webp',
                'category'    => 'Cérémonies & Distinction',
                'location'    => 'Abidjan, Côte d’Ivoire',
                'date'        => '08 Octobre 2026',
                'description' => "Rassemblement des membres du Conseil d’Administration, du Secrétariat Général et des coordonnateurs des sections régionales à l'occasion du 26e anniversaire.",
            ),
            array(
                'title'       => 'Conférence de presse sur la transparence électorale et la paix sociale',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-14-at-15.21.15-2.webp',
                'category'    => 'Conférences & Presse',
                'location'    => 'Abidjan, Cocody',
                'date'        => '02 Septembre 2026',
                'description' => "Restitution publique des recommandations du MIDH aux institutions nationales pour la garantie d'un climat électoral démocratique, inclusif et apaisé.",
            ),
            array(
                'title'       => 'Caravane de sensibilisation aux droits civils et politiques',
                'image'       => 'https://cms.midh-ci.org/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-14-at-15.21.16.webp',
                'category'    => 'Éducation civique & Dialogue',
                'location'    => 'Daloa, Région du Haut-Sassandra',
                'date'        => '18 Août 2026',
                'description' => "Échanges directs avec les jeunes et les associations de femmes sur la prévention des conflits et la promotion de l'État de droit.",
            ),
        );

        $initial_videos = array(
            array(
                'title'       => "Reportage officiel : 26 ans d'engagement du MIDH pour les droits humains",
                'video_url'   => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'duration'    => '12:45',
                'source'      => 'YouTube',
                'category'    => 'Plaidoyer & Sommets',
                'location'    => 'Abidjan, Côte d’Ivoire',
                'date'        => 'Octobre 2026',
                'description' => "Rétrospective institutionnelle sur les actions majeures menées par le MIDH depuis sa fondation le 8 octobre 2000 : assistance juridique, monitoring électoral et plaidoyer international.",
            ),
            array(
                'title'       => "Intervention télévisée : La protection des libertés fondamentales en Côte d'Ivoire",
                'video_url'   => 'https://www.youtube.com/watch?v=ScMzIvxBSi4',
                'duration'    => '08:20',
                'source'      => 'Télévision',
                'category'    => 'Plaidoyer & Sommets',
                'location'    => 'Abidjan, Plateau',
                'date'        => 'Septembre 2026',
                'description' => "Prise de parole de la direction exécutive du MIDH sur le respect des droits humains, le renforcement du système judiciaire et l'égalité des chances.",
            ),
            array(
                'title'       => "Atelier national : La justice de proximité au service des populations vulnérables",
                'video_url'   => 'https://www.youtube.com/watch?v=L_LUpnjgPso',
                'duration'    => '15:10',
                'source'      => 'YouTube',
                'category'    => 'Formations & Renforcement',
                'location'    => 'Bouaké, Région du Gbêkê',
                'date'        => 'Août 2026',
                'description' => "Synthèse des travaux et témoignages des bénéficiaires des cliniques juridiques mobiles déployées dans les 20 sections territoriales du MIDH.",
            ),
            array(
                'title'       => "Conférence de presse : Déclaration conjointe sur la transparence du scrutin",
                'video_url'   => 'https://www.youtube.com/watch?v=kJQP7kiw5Fk',
                'duration'    => '06:35',
                'source'      => 'YouTube',
                'category'    => 'Conférences & Presse',
                'location'    => 'Abidjan, Cocody',
                'date'        => 'Juillet 2026',
                'description' => "Lecture de la déclaration officielle du MIDH et des partenaires de la société civile appelant à un processus électoral pacifique, transparent et respectueux des libertés.",
            ),
        );

        $order = 1;
        // Insertion des 8 photos officielles
        foreach ($initial_photos as $p) {
            $post_id = wp_insert_post(array(
                'post_title'   => $p['title'],
                'post_type'    => 'midh_gallery',
                'post_status'  => 'publish',
                'menu_order'   => $order++,
                'post_excerpt' => $p['description'],
            ));

            if ($post_id && !is_wp_error($post_id)) {
                update_post_meta($post_id, 'media_type', 'photo');
                update_post_meta($post_id, 'media_url', esc_url_raw($p['image']));
                update_post_meta($post_id, 'category_name', sanitize_text_field($p['category']));
                update_post_meta($post_id, 'location', sanitize_text_field($p['location']));
                update_post_meta($post_id, 'event_date', sanitize_text_field($p['date']));
                update_post_meta($post_id, 'show_on_home', '1');
                update_post_meta($post_id, 'description', sanitize_textarea_field($p['description']));
            }
        }

        // Insertion des 4 reportages vidéo officiels
        foreach ($initial_videos as $v) {
            $post_id = wp_insert_post(array(
                'post_title'   => $v['title'],
                'post_type'    => 'midh_gallery',
                'post_status'  => 'publish',
                'menu_order'   => $order++,
                'post_excerpt' => $v['description'],
            ));

            if ($post_id && !is_wp_error($post_id)) {
                $ytid = '';
                if (preg_match('/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|(?:embed|v)\/))([\w-]{11})/', $v['video_url'], $m)) {
                    $ytid = $m[1];
                }
                update_post_meta($post_id, 'media_type', 'video');
                update_post_meta($post_id, 'video_url', esc_url_raw($v['video_url']));
                update_post_meta($post_id, 'youtube_id', $ytid);
                update_post_meta($post_id, 'media_url', $ytid ? 'https://img.youtube.com/vi/' . $ytid . '/maxresdefault.jpg' : '');
                update_post_meta($post_id, 'video_duration', sanitize_text_field($v['duration']));
                update_post_meta($post_id, 'video_source', sanitize_text_field($v['source']));
                update_post_meta($post_id, 'category_name', sanitize_text_field($v['category']));
                update_post_meta($post_id, 'location', sanitize_text_field($v['location']));
                update_post_meta($post_id, 'event_date', sanitize_text_field($v['date']));
                update_post_meta($post_id, 'show_on_home', '0');
                update_post_meta($post_id, 'description', sanitize_textarea_field($v['description']));
            }
        }
    }

    /**
     * Endpoint REST API dédié /wp-json/midh/v1/team
     * Retourne les membres de la direction et de l'organigramme avec métadonnées complètes
     */
    public function get_team_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_team',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
        ));

        $members = array();

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();

                $raw_photo = get_post_meta($id, 'photo_url', true);
                if (empty($raw_photo) && has_post_thumbnail($id)) {
                    $raw_photo = get_the_post_thumbnail_url($id, 'large');
                }
                if (empty($raw_photo) && has_post_thumbnail($id)) {
                    $raw_photo = get_the_post_thumbnail_url($id, 'full');
                }

                $raw_status = strtolower(trim(get_post_meta($id, 'mandate_status', true) ?: 'actuel'));
                $mandate_status = (strpos($raw_status, 'ancien') !== false || $raw_status === 'former') ? 'ancien' : 'actuel';

                $members[] = array(
                    'id'            => $id,
                    'fullName'      => get_the_title(),
                    'role'          => get_post_meta($id, 'role', true) ?: 'Membre de la Direction',
                    'photoUrl'      => $raw_photo ? esc_url_raw($raw_photo) : '',
                    'biography'     => get_post_meta($id, 'biography', true) ?: (get_the_excerpt() ?: ''),
                    'mandateStatus' => $mandate_status,
                    'mandatePeriod' => get_post_meta($id, 'mandate_period', true) ?: '',
                    'email'         => get_post_meta($id, 'email', true) ?: '',
                    'linkedin'      => get_post_meta($id, 'linkedin', true) ?: '',
                    'twitter'       => get_post_meta($id, 'twitter', true) ?: '',
                    'order'         => (int) get_post_field('menu_order', $id),
                );
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response($members, 200);
    }

    /**
     * Endpoint REST API /wp-json/midh/v1/gallery
     */
    public function get_gallery_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_gallery',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'orderby'        => 'menu_order date',
            'order'          => 'DESC',
        ));

        $photos = array();
        $videos = array();
        $home_slides = array();

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();

                $media_type     = get_post_meta($id, 'media_type', true) ?: 'photo';
                $media_url      = get_post_meta($id, 'media_url', true) ?: '';
                if (!$media_url && has_post_thumbnail($id)) {
                    $media_url = get_the_post_thumbnail_url($id, 'full');
                }
                $video_url      = get_post_meta($id, 'video_url', true) ?: '';
                $video_embed    = get_post_meta($id, 'video_embed', true) ?: '';
                $video_duration = get_post_meta($id, 'video_duration', true) ?: '';
                $video_source   = get_post_meta($id, 'video_source', true) ?: 'YouTube';
                $category_name  = get_post_meta($id, 'category_name', true) ?: 'Formations & Renforcement';
                $location       = get_post_meta($id, 'location', true) ?: 'Abidjan, Côte d\'Ivoire';
                $event_date     = get_post_meta($id, 'event_date', true) ?: get_the_date('F Y');
                $show_on_home   = get_post_meta($id, 'show_on_home', true);
                $is_home        = ($show_on_home === '1' || $show_on_home === true || $show_on_home === '');
                $description    = get_post_meta($id, 'description', true) ?: (get_the_excerpt() ?: '');

                // Extraction YouTube ID si lien YouTube fourni
                $youtube_id = '';
                if (!empty($video_url)) {
                    if (preg_match('/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|(?:embed|v)\/))([\w-]{11})/', $video_url, $matches)) {
                        $youtube_id = $matches[1];
                    }
                }

                if ($media_type === 'video') {
                    $item = array(
                        'id'          => $id,
                        'title'       => get_the_title(),
                        'video_url'   => $video_url,
                        'video_embed' => $video_embed,
                        'youtube_id'  => $youtube_id,
                        'thumbnail'   => $media_url ?: ($youtube_id ? 'https://img.youtube.com/vi/' . $youtube_id . '/maxresdefault.jpg' : ''),
                        'date'        => $event_date,
                        'duration'    => $video_duration ?: 'Vidéo',
                        'source'      => $video_source ?: 'YouTube',
                        'description' => $description,
                        'location'    => $location,
                        'category'    => $category_name,
                    );
                    $videos[] = $item;
                } else {
                    $item = array(
                        'id'           => $id,
                        'title'        => get_the_title(),
                        'category'     => $category_name,
                        'image'        => $media_url,
                        'date'         => $event_date,
                        'location'     => $location,
                        'description'  => $description,
                        'show_on_home' => $is_home,
                    );
                    $photos[] = $item;
                    if ($is_home && $media_url) {
                        $home_slides[] = $item;
                    }
                }
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response(array(
            'photos'     => $photos,
            'videos'     => $videos,
            'homeSlides' => $home_slides,
            'total'      => count($photos) + count($videos),
        ), 200);
    }

    /**
     * Contrôle d'accès sécurisé pour le Pont Antigravity & la Réparation
     */
    private function get_bridge_secret() {
        if (defined('MIDH_BRIDGE_SECRET') && is_string(MIDH_BRIDGE_SECRET) && MIDH_BRIDGE_SECRET !== '') {
            return MIDH_BRIDGE_SECRET;
        }
        $stored = get_option('midh_bridge_secret', '');
        if (!is_string($stored) || strlen($stored) < 24) {
            $stored = wp_generate_password(40, false, false);
            update_option('midh_bridge_secret', $stored, false);
        }
        return $stored;
    }

    public function check_bridge_permission($request) {
        if (current_user_can('manage_options')) {
            return true;
        }
        $header_key = (string) $request->get_header('x_midh_key');
        $configured_bridge = $this->get_bridge_secret();
        if (!empty($header_key) && !empty($configured_bridge) && hash_equals($configured_bridge, $header_key)) {
            return true;
        }
        return new WP_Error('rest_forbidden', __('Accès refusé : authentification requise.', 'midh-headless'), array('status' => 403));
    }

    public function check_donation_record_permission($request) {
        if (current_user_can('manage_options')) {
            return true;
        }
        $header_key = (string) $request->get_header('x_midh_key');
        if (empty($header_key)) {
            $auth_header = (string) $request->get_header('authorization');
            if (stripos($auth_header, 'Bearer ') === 0) {
                $header_key = trim(substr($auth_header, 7));
            }
        }
        if (empty($header_key)) {
            return new WP_Error('rest_forbidden', __('Authentification requise pour enregistrer un don.', 'midh-headless'), array('status' => 401));
        }
        $bridge_secret = $this->get_bridge_secret();
        $reval_token   = (string) get_option('midh_revalidate_token', '');
        if ((!empty($bridge_secret) && hash_equals($bridge_secret, $header_key)) ||
            (!empty($reval_token) && hash_equals($reval_token, $header_key))) {
            return true;
        }
        return new WP_Error('rest_forbidden', __('Clé d\'authentification invalide.', 'midh-headless'), array('status' => 403));
    }

    /**
     * Endpoint API REST pour la réparation des médias
     */
    public function repair_and_sync_endpoint($request) {
        $results = $this->execute_repair_and_sync();
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Synchronisation et réparation des médias MIDH exécutées avec succès !',
            'summary' => $results,
        ), 200);
    }

    /**
     * Endpoint API REST de pont d'administration
     */
    public function bridge_command_endpoint($request) {
        $action = sanitize_key((string) $request->get_param('action'));
        if ($action === 'ping') {
            return new WP_REST_Response(array('status' => 'ok', 'cms' => 'MIDH Headless CMS', 'version' => '1.5.0'), 200);
        }
        if ($action === 'repair') {
            $res = $this->execute_repair_and_sync();
            return new WP_REST_Response(array('success' => true, 'summary' => $res), 200);
        }
        if ($action === 'set_option') {
            $name = sanitize_text_field((string) $request->get_param('name'));
            $allowed_options = array(
                'midh_frontend_url',
                'midh_revalidate_token',
                'midh_org_name',
                'midh_creation_date',
                'midh_members_count',
                'midh_sections_count',
                'midh_address',
                'midh_phone',
                'midh_whatsapp',
                'midh_email',
                'midh_about_hero_tag',
                'midh_about_hero_title',
                'midh_about_hero_subtitle',
                'midh_about_history_p1',
                'midh_about_history_p2',
                'midh_about_mission',
                'midh_about_vision',
                'midh_about_values',
                'midh_about_team_photo',
            );
            if (!in_array($name, $allowed_options, true)) {
                return new WP_REST_Response(array('error' => 'Option non autorisée'), 403);
            }
            $raw_value = $request->get_param('value');
            if (in_array($name, array('midh_frontend_url', 'midh_about_team_photo'), true)) {
                $value = esc_url_raw((string) $raw_value);
            } else {
                $value = sanitize_textarea_field((string) $raw_value);
            }
            update_option($name, $value);
            return new WP_REST_Response(array('success' => true, 'name' => $name), 200);
        }
        return new WP_REST_Response(array('error' => 'Action inconnue'), 400);
    }

    /**
     * Moteur central de réparation et de synchronisation des médias MIDH
     */
    public function execute_repair_and_sync() {
        global $wpdb;

        $results = array(
            'url_replacements'    => 0,
            'attachments_created' => 0,
            'slides_linked'       => 0,
            'projects_linked'     => 0,
            'documents_fixed'     => 0,
            'options_updated'     => 0,
            'details'             => array(),
        );

        $local_domain = 'http://midh-cms.local';
        $online_domain = 'https://cms.midh-ci.org';

        // 1. Remplacement d'URLs dans la base de données
        $r1 = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} SET guid = REPLACE(guid, %s, %s) WHERE guid LIKE %s",
            $local_domain, $online_domain, '%' . $wpdb->esc_like($local_domain) . '%'
        ));
        $r2 = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
            $local_domain, $online_domain, '%' . $wpdb->esc_like($local_domain) . '%'
        ));
        $r3 = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_value LIKE %s",
            $local_domain, $online_domain, '%' . $wpdb->esc_like($local_domain) . '%'
        ));
        $results['url_replacements'] = intval($r1) + intval($r2) + intval($r3);

        // 2. Scan et enregistrement des fichiers dans uploads/2026/10
        $upload_dir = wp_upload_dir();
        $target_dir = $upload_dir['basedir'] . '/2026/10';

        if (is_dir($target_dir)) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/media.php');

            $files = scandir($target_dir);
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                // Ignorer les miniatures générées automatiquement (ex: image-150x150.webp)
                if (preg_match('/-\d+x\d+\.(webp|jpg|jpeg|png)$/i', $file)) {
                    continue;
                }

                $file_path = $target_dir . '/' . $file;
                if (!is_file($file_path)) {
                    continue;
                }

                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (!in_array($ext, array('webp', 'jpg', 'jpeg', 'png', 'pdf'))) {
                    continue;
                }

                $rel_path = '2026/10/' . $file;

                // Vérifier si la pièce jointe existe déjà
                $existing_attach = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
                    $rel_path
                ));

                if (!$existing_attach) {
                    $file_url = $upload_dir['baseurl'] . '/' . $rel_path;
                    $wp_filetype = wp_check_filetype($file, null);

                    $attachment = array(
                        'guid'           => $file_url,
                        'post_mime_type' => $wp_filetype['type'],
                        'post_title'     => preg_replace('/\.[^.]+$/', '', $file),
                        'post_content'   => '',
                        'post_status'    => 'inherit'
                    );

                    $attach_id = wp_insert_attachment($attachment, $file_path);
                    if (!is_wp_error($attach_id) && $attach_id > 0) {
                        $attach_data = wp_generate_attachment_metadata($attach_id, $file_path);
                        wp_update_attachment_metadata($attach_id, $attach_data);
                        update_post_meta($attach_id, '_wp_attached_file', $rel_path);
                        $results['attachments_created']++;
                        $results['details'][] = "Attachment créé ID {$attach_id} pour {$file}";
                    }
                }
            }
        }

        // 3. Liaison intelligente pour les Slides (midh_slide)
        $slides = get_posts(array(
            'post_type'      => 'midh_slide',
            'posts_per_page' => -1,
            'post_status'    => 'any',
        ));

        $slide_map = array(
            'charge'      => 'Image-charge-de-programme-MIDH.webp',
            'chargé'      => 'Image-charge-de-programme-MIDH.webp',
            'programme'   => 'Image-charge-de-programme-MIDH.webp',
            'monitoring'  => 'Image-agent-de-monitoring-woroba.webp',
            'woroba'      => 'Image-agent-de-monitoring-woroba.webp',
            'forces'      => 'WhatsApp-Image-2026-10-14-at-15.06.42.webp',
            'ordre'       => 'WhatsApp-Image-2026-10-14-at-15.06.42.webp',
            'arme'        => 'WhatsApp-Image-2026-10-14-at-15.06.42.webp',
            'partenaire'  => 'WhatsApp-Image-2026-10-14-at-15.06.38-1.webp',
            'reunion'     => 'Vue-de-la-salle.webp',
            'réunion'     => 'Vue-de-la-salle.webp',
            'sommet'      => 'WhatsApp-Image-2026-10-14-at-15.21.15-2.webp',
        );

        foreach ($slides as $slide) {
            $title_lower = strtolower($slide->post_title);
            $matched_file = null;

            foreach ($slide_map as $kw => $filename) {
                if (strpos($title_lower, $kw) !== false) {
                    $matched_file = $filename;
                    break;
                }
            }

            if (!$matched_file) {
                $matched_file = 'Photo-de-famille-2.webp';
            }

            $attach_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                '%' . $matched_file
            ));

            if ($attach_id) {
                set_post_thumbnail($slide->ID, $attach_id);
                $results['slides_linked']++;
                $results['details'][] = "Slide {$slide->ID} ({$slide->post_title}) -> Image ID {$attach_id} ({$matched_file})";
            }
        }

        // 4. Liaison intelligente pour les Projets (midh_project)
        $projects = get_posts(array(
            'post_type'      => 'midh_project',
            'posts_per_page' => -1,
            'post_status'    => 'any',
        ));

        foreach ($projects as $proj) {
            $attach_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                '%WhatsApp-Image-2026-10-14-at-15.21.16.webp%'
            ));
            if (!$attach_id) {
                $attach_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                    '%Photo-de-famille-2.webp%'
                ));
            }
            if ($attach_id) {
                set_post_thumbnail($proj->ID, $attach_id);
                $attach_url = wp_get_attachment_url($attach_id);
                update_post_meta($proj->ID, 'cover_image', $attach_url);
                $results['projects_linked']++;
                $results['details'][] = "Projet {$proj->ID} ({$proj->post_title}) -> Image ID {$attach_id}";
            }
        }

        // 5. Réparation des Documents PDF (midh_document)
        $documents = get_posts(array(
            'post_type'      => 'midh_document',
            'posts_per_page' => -1,
            'post_status'    => 'any',
        ));

        $pdf_map = array(
            'edan_2025'         => 'EDAN_2025-RAPPORT-DOBSERVATION.pdf',
            'recueil'           => 'RECUEIL-DES-RAPPORTS-DENQUETE-CAL-1-1.pdf',
            'agir'              => 'RAPPORT-COMPILE-DU-PROJET-AGIR-ENSEMBLE.pdf',
            'sensibilisation'   => 'RAPPORT-DE-SENSIBILISATION_EDAN-final-2025.pdf',
            'presidentielle'    => 'Rapport_dObservation_du_scrutin_PRESIDENTIELLE_SK.pdf',
            'protect'           => 'MIDH_rapport-alternatif-PROJET-PROTECT.pdf',
        );

        foreach ($documents as $doc) {
            $slug_lower = strtolower($doc->post_name . ' ' . $doc->post_title);
            $matched_pdf = null;

            foreach ($pdf_map as $kw => $filename) {
                if (strpos($slug_lower, $kw) !== false) {
                    $matched_pdf = $filename;
                    break;
                }
            }

            if ($matched_pdf) {
                $pdf_url = $upload_dir['baseurl'] . '/2026/10/' . $matched_pdf;
                update_post_meta($doc->ID, 'file_url', $pdf_url);
                update_post_meta($doc->ID, 'file_format', 'PDF');
                $results['documents_fixed']++;
                $results['details'][] = "Document {$doc->ID} ({$doc->post_title}) -> {$pdf_url}";
            } else {
                $current_url = get_post_meta($doc->ID, 'file_url', true);
                if ($current_url && strpos($current_url, 'midh-cms.local') !== false) {
                    $fixed_url = str_replace('http://midh-cms.local', 'https://cms.midh-ci.org', $current_url);
                    update_post_meta($doc->ID, 'file_url', $fixed_url);
                    $results['documents_fixed']++;
                }
            }
        }

        // 6. Mise à jour des options globales du MIDH (sans écraser les secrets configurés)
        if (!get_option('midh_frontend_url')) {
            update_option('midh_frontend_url', 'https://www.midh-ci.org');
        }
        update_option('midh_about_team_photo', $upload_dir['baseurl'] . '/2026/10/Photo-de-famille-2.webp');
        $results['options_updated'] = 2;

        // 7. Déclenchement de la revalidation Next.js Vercel si le jeton est configuré
        $frontend_base = untrailingslashit(get_option('midh_frontend_url', 'https://www.midh-ci.org'));
        $reval_token = get_option('midh_revalidate_token', '');
        if (!empty($frontend_base) && !empty($reval_token)) {
            $reval_url = $frontend_base . '/api/revalidate?secret=' . urlencode($reval_token) . '&tag=wordpress';
            $res = wp_remote_get($reval_url, array('timeout' => 5));
            $results['revalidation_status'] = !is_wp_error($res) ? wp_remote_retrieve_response_code($res) : 'error';
        } else {
            $results['revalidation_status'] = 'skipped_missing_token';
        }

        return $results;
    }

    /**
     * Personnalisation des colonnes pour la liste des Abonnés Newsletter
     */
    public function customize_subscriber_columns($columns) {
        $new = array();
        if (isset($columns['cb'])) {
            $new['cb'] = $columns['cb'];
        }
        $new['title']               = __('Adresse e-mail de l\'abonné', 'midh-headless');
        $new['midh_sub_status']     = __('Statut', 'midh-headless');
        $new['midh_sub_date']       = __('Date d\'inscription', 'midh-headless');
        $new['midh_sub_source']     = __('Origine', 'midh-headless');
        return $new;
    }

    public function render_subscriber_custom_column($column, $post_id) {
        if ($column === 'midh_sub_status') {
            $status = get_post_meta($post_id, 'subscriber_status', true) ?: 'Actif';
            echo '<span style="display:inline-block; background:#dcfce7; color:#166534; font-weight:700; padding:4px 10px; border-radius:12px; font-size:12px; border:1px solid #bbf7d0;">✅ ' . esc_html($status) . '</span>';
        } elseif ($column === 'midh_sub_date') {
            $date = get_post_meta($post_id, 'subscription_date', true);
            if (!$date) {
                $date = get_the_date('d/m/Y H:i', $post_id);
            } else {
                $timestamp = strtotime($date);
                $date = $timestamp ? date('d/m/Y H:i', $timestamp) : $date;
            }
            echo '<strong>' . esc_html($date) . '</strong>';
        } elseif ($column === 'midh_sub_source') {
            $source = get_post_meta($post_id, 'subscriber_source', true) ?: 'Site Web MIDH';
            echo '<span style="color:#475569; font-size:12.5px;">🌐 ' . esc_html($source) . '</span>';
        }
    }

    /**
     * Bouton d'exportation Excel / CSV en haut de la liste des abonnés
     */
    public function render_subscriber_export_button($which) {
        $screen = get_current_screen();
        if ($screen && $screen->post_type === 'midh_subscriber' && $which === 'top') {
            $export_url = admin_url('admin-post.php?action=midh_export_subscribers&_wpnonce=' . wp_create_nonce('midh_export_subscribers_nonce'));
            echo '<div class="alignleft actions" style="display:inline-flex; align-items:center; margin-left:10px;">';
            echo '<a href="' . esc_url($export_url) . '" class="button button-primary" style="background:#005a36; border-color:#00462a; font-weight:bold; height:32px; line-height:30px; display:inline-flex; align-items:center; gap:6px; box-shadow:0 2px 4px rgba(0,90,54,0.2);">';
            echo '<span>📥</span> <span>Exporter la liste des abonnés (Excel / CSV)</span>';
            echo '</a>';
            echo '</div>';
        }
    }

    /**
     * Traitement du téléchargement du fichier CSV d'exportation
     */
    public function export_subscribers_csv() {
        if (!current_user_can('edit_others_posts')) {
            wp_die(__('Autorisations insuffisantes.', 'midh-headless'), 403);
        }
        check_admin_referer('midh_export_subscribers_nonce');

        $query = new WP_Query(array(
            'post_type'      => 'midh_subscriber',
            'post_status'    => array('publish', 'private'),
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $filename = 'midh-abonnes-newsletter-' . date('Y-m-d_H-i') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // BOM UTF-8 pour ouverture parfaite dans Microsoft Excel sur Mac et Windows
        echo "\xEF\xBB\xBF";

        // Délimiteur point-virgule (standard francophone Excel)
        $output = fopen('php://output', 'w');
        fputcsv($output, array('Adresse Email', 'Date d\'inscription', 'Statut', 'Origine'), ';');

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                $email = get_the_title();
                $date = get_post_meta($id, 'subscription_date', true) ?: get_the_date('Y-m-d H:i:s', $id);
                $status = get_post_meta($id, 'subscriber_status', true) ?: 'Actif';
                $source = get_post_meta($id, 'subscriber_source', true) ?: 'Site Web MIDH';

                fputcsv($output, array($email, $date, $status, $source), ';');
            }
            wp_reset_postdata();
        }

        fclose($output);
        exit;
    }

    /**
     * Personnalisation des colonnes de l'Historique des Dons & Mécénat MIDH
     */
    public function customize_donation_columns($columns) {
        $new = array();
        if (isset($columns['cb'])) {
            $new['cb'] = $columns['cb'];
        }
        $new['title']           = __('Référence Transaction', 'midh-headless');
        $new['midh_donor_name'] = __('Donateur / Organisation', 'midh-headless');
        $new['midh_donor_type'] = __('Qualité', 'midh-headless');
        $new['midh_amount']     = __('Montant (FCFA)', 'midh-headless');
        $new['midh_contact']    = __('Contact Donateur', 'midh-headless');
        $new['midh_gateway']    = __('Moyen de Paiement', 'midh-headless');
        $new['midh_status']     = __('Statut du Don', 'midh-headless');
        $new['date']            = __('Date du versement', 'midh-headless');
        return $new;
    }

    public function render_donation_custom_column($column, $post_id) {
        if ($column === 'midh_donor_name') {
            $name = get_post_meta($post_id, 'donor_name', true) ?: 'Donateur Anonyme';
            $rep  = get_post_meta($post_id, 'representative_name', true);
            echo '<strong>' . esc_html($name) . '</strong>';
            if ($rep) {
                echo '<div style="font-size:11.5px; color:#64748b;">Représenté par : ' . esc_html($rep) . '</div>';
            }
        } elseif ($column === 'midh_donor_type') {
            $type = get_post_meta($post_id, 'donor_type', true) ?: 'Particulier';
            $is_org = (strtolower($type) === 'organisation' || strtolower($type) === 'organisation / partenaire');
            $bg = $is_org ? '#e0f2fe' : '#f0fdf4';
            $color = $is_org ? '#0369a1' : '#15803d';
            $border = $is_org ? '#bae6fd' : '#bbf7d0';
            $label = $is_org ? '🏢 Organisation' : '👤 Particulier';
            echo '<span style="display:inline-block; background:' . esc_attr($bg) . '; color:' . esc_attr($color) . '; font-weight:600; padding:3px 9px; border-radius:8px; font-size:11.5px; border:1px solid ' . esc_attr($border) . ';">' . esc_html($label) . '</span>';
        } elseif ($column === 'midh_amount') {
            $amount = get_post_meta($post_id, 'donation_amount', true);
            $formatted = $amount ? number_format((float)$amount, 0, ',', ' ') . ' FCFA' : '-';
            echo '<strong style="color:#005a36; font-size:13.5px; font-weight:800;">' . esc_html($formatted) . '</strong>';
        } elseif ($column === 'midh_contact') {
            $email = get_post_meta($post_id, 'donor_email', true);
            $phone = get_post_meta($post_id, 'donor_phone', true);
            echo '<div style="font-size:12px; line-height:1.45;">';
            if ($email) {
                echo '<div><a href="mailto:' . esc_attr($email) . '" style="text-decoration:none; color:#005a36;">📧 ' . esc_html($email) . '</a></div>';
            }
            if ($phone) {
                echo '<div style="color:#64748b;">📞 ' . esc_html($phone) . '</div>';
            }
            echo '</div>';
        } elseif ($column === 'midh_gateway') {
            $gateway = get_post_meta($post_id, 'payment_method', true) ?: 'WiniPayer';
            echo '<span style="font-size:12px; color:#475569;">💳 ' . esc_html($gateway) . '</span>';
        } elseif ($column === 'midh_status') {
            $status = get_post_meta($post_id, 'donation_status', true) ?: 'Validé & Encaissé';
            $is_ok = (stripos($status, 'valid') !== false || stripos($status, 'encaiss') !== false);
            $bg = $is_ok ? '#dcfce7' : '#fef9c3';
            $color = $is_ok ? '#166534' : '#854d0e';
            $border = $is_ok ? '#bbf7d0' : '#fde047';
            echo '<span style="display:inline-block; background:' . esc_attr($bg) . '; color:' . esc_attr($color) . '; font-weight:700; padding:3px 9px; border-radius:12px; font-size:11.5px; border:1px solid ' . esc_attr($border) . ';">' . ($is_ok ? '✅ ' : '⏳ ') . esc_html($status) . '</span>';
        }
    }

    /**
     * Bouton d'exportation CSV en haut de la table des dons
     */
    public function render_donation_export_button($which) {
        $screen = get_current_screen();
        if ($screen && $screen->post_type === 'midh_donation' && $which === 'top') {
            $export_url = admin_url('admin-post.php?action=midh_export_donations&_wpnonce=' . wp_create_nonce('midh_export_donations_nonce'));
            echo '<div class="alignleft actions" style="display:inline-flex; align-items:center; margin-left:10px;">';
            echo '<a href="' . esc_url($export_url) . '" class="button button-primary" style="background:#005a36; border-color:#00462a; font-weight:bold; height:32px; line-height:30px; display:inline-flex; align-items:center; gap:6px; box-shadow:0 2px 4px rgba(0,90,54,0.2);">';
            echo '<span>📥</span> <span>Exporter le registre des dons (Excel / CSV)</span>';
            echo '</a>';
            echo '</div>';
        }
    }

    /**
     * Traitement de l'exportation CSV du registre des dons
     */
    public function export_donations_csv() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Autorisations insuffisantes. Accès réservé aux administrateurs.', 'midh-headless'), 403);
        }
        check_admin_referer('midh_export_donations_nonce');

        $query = new WP_Query(array(
            'post_type'      => 'midh_donation',
            'post_status'    => array('publish', 'private'),
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $filename = 'midh-registre-des-dons-' . date('Y-m-d_H-i') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');
        fputcsv($output, array(
            'Référence Transaction',
            'Date & Heure',
            'Donateur / Organisation',
            'Représentant',
            'Qualité',
            'Montant (FCFA)',
            'Adresse Email',
            'Numéro Téléphone',
            'Moyen de Paiement',
            'Statut'
        ), ';');

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id        = get_the_ID();
                $ref       = get_the_title();
                $date      = get_the_date('Y-m-d H:i:s', $id);
                $donor     = get_post_meta($id, 'donor_name', true) ?: '';
                $rep       = get_post_meta($id, 'representative_name', true) ?: '';
                $type      = get_post_meta($id, 'donor_type', true) ?: 'Particulier';
                $amount    = get_post_meta($id, 'donation_amount', true) ?: '0';
                $email     = get_post_meta($id, 'donor_email', true) ?: '';
                $phone     = get_post_meta($id, 'donor_phone', true) ?: '';
                $gateway   = get_post_meta($id, 'payment_method', true) ?: 'WiniPayer';
                $status    = get_post_meta($id, 'donation_status', true) ?: 'Validé & Encaissé';

                fputcsv($output, array($ref, $date, $donor, $rep, $type, $amount, $email, $phone, $gateway, $status), ';');
            }
            wp_reset_postdata();
        }

        fclose($output);
        exit;
    }

    /**
     * Boîte de métadonnées pour l'administration détaillée d'un don
     */
    public function render_donation_meta_box($post) {
        wp_nonce_field('midh_donation_meta_save', 'midh_donation_nonce');
        $donor_name   = get_post_meta($post->ID, 'donor_name', true);
        $donor_type   = get_post_meta($post->ID, 'donor_type', true) ?: 'particulier';
        $rep_name     = get_post_meta($post->ID, 'representative_name', true);
        $donor_email  = get_post_meta($post->ID, 'donor_email', true);
        $donor_phone  = get_post_meta($post->ID, 'donor_phone', true);
        $amount       = get_post_meta($post->ID, 'donation_amount', true);
        $method       = get_post_meta($post->ID, 'payment_method', true) ?: 'WiniPayer (Mobile Money & Carte Bancaire)';
        $status       = get_post_meta($post->ID, 'donation_status', true) ?: 'Validé & Encaissé par la Trésorerie';
        $notes        = get_post_meta($post->ID, 'donation_notes', true);
        ?>
        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; padding:12px 0;">
            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">👤 Nom complet ou Raison Sociale :</label>
                <input type="text" name="midh_donor_name" value="<?php echo esc_attr($donor_name); ?>" class="widefat" placeholder="ex: Koffi Kouassi / Société Civile" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">🏷️ Qualité du Donateur :</label>
                <select name="midh_donor_type" class="widefat">
                    <option value="particulier" <?php selected($donor_type, 'particulier'); ?>>Particulier</option>
                    <option value="organisation" <?php selected($donor_type, 'organisation'); ?>>Organisation / Partenaire / Entreprise</option>
                </select>
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">🤝 Nom du Représentant Légal (si organisation) :</label>
                <input type="text" name="midh_rep_name" value="<?php echo esc_attr($rep_name); ?>" class="widefat" placeholder="ex: M. le Directeur Général" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">💰 Montant du don (FCFA) :</label>
                <input type="number" step="100" name="midh_amount" value="<?php echo esc_attr($amount); ?>" class="widefat" placeholder="ex: 25000" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📧 Adresse E-mail du Donateur :</label>
                <input type="email" name="midh_donor_email" value="<?php echo esc_attr($donor_email); ?>" class="widefat" placeholder="ex: donateur@domaine.com" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📞 Numéro de Téléphone :</label>
                <input type="text" name="midh_donor_phone" value="<?php echo esc_attr($donor_phone); ?>" class="widefat" placeholder="ex: +225 07 00 00 00 00" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">💳 Passerelle / Mode de Règlement :</label>
                <input type="text" name="midh_payment_method" value="<?php echo esc_attr($method); ?>" class="widefat" placeholder="ex: WiniPayer (Mobile Money & Carte Bancaire)" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">⚖️ Statut comptable & Trésorerie :</label>
                <select name="midh_donation_status" class="widefat">
                    <option value="Validé & Encaissé par la Trésorerie" <?php selected($status, 'Validé & Encaissé par la Trésorerie'); ?>>Validé & Encaissé par la Trésorerie</option>
                    <option value="En attente de confirmation bancaire" <?php selected($status, 'En attente de confirmation bancaire'); ?>>En attente de confirmation</option>
                    <option value="Annulé / Échoué" <?php selected($status, 'Annulé / Échoué'); ?>>Annulé / Échoué</option>
                </select>
            </div>
        </div>

        <div style="margin-top:12px;">
            <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📝 Notes internes & Mention d'affectation :</label>
            <textarea name="midh_donation_notes" rows="3" class="widefat" placeholder="Affectation statutaire, remerciements personnalisés..."><?php echo esc_textarea($notes); ?></textarea>
        </div>
        <?php
    }

    public function save_midh_donation_meta_box($post_id, $post) {
        if (!isset($_POST['midh_donation_nonce']) || !wp_verify_nonce($_POST['midh_donation_nonce'], 'midh_donation_meta_save')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['midh_donor_name'])) {
            update_post_meta($post_id, 'donor_name', sanitize_text_field($_POST['midh_donor_name']));
        }
        if (isset($_POST['midh_donor_type'])) {
            update_post_meta($post_id, 'donor_type', sanitize_text_field($_POST['midh_donor_type']));
        }
        if (isset($_POST['midh_rep_name'])) {
            update_post_meta($post_id, 'representative_name', sanitize_text_field($_POST['midh_rep_name']));
        }
        if (isset($_POST['midh_amount'])) {
            update_post_meta($post_id, 'donation_amount', sanitize_text_field($_POST['midh_amount']));
        }
        if (isset($_POST['midh_donor_email'])) {
            update_post_meta($post_id, 'donor_email', sanitize_email($_POST['midh_donor_email']));
        }
        if (isset($_POST['midh_donor_phone'])) {
            update_post_meta($post_id, 'donor_phone', sanitize_text_field($_POST['midh_donor_phone']));
        }
        if (isset($_POST['midh_payment_method'])) {
            update_post_meta($post_id, 'payment_method', sanitize_text_field($_POST['midh_payment_method']));
        }
        if (isset($_POST['midh_donation_status'])) {
            update_post_meta($post_id, 'donation_status', sanitize_text_field($_POST['midh_donation_status']));
        }
        if (isset($_POST['midh_donation_notes'])) {
            update_post_meta($post_id, 'donation_notes', sanitize_textarea_field($_POST['midh_donation_notes']));
        }
    }

    /**
     * Endpoint API REST pour enregistrer automatiquement un don depuis Next.js
     * Route : POST /wp-json/midh/v1/donations/record
     */
    public function register_donation_endpoint($request) {
        $params = $request->get_json_params() ?: $request->get_params();

        $reference = sanitize_text_field($params['reference'] ?? '');
        if (empty($reference)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Référence de transaction requise.',
            ), 400);
        }

        // Vérifier si le don existe déjà dans WordPress
        $existing = get_page_by_title($reference, OBJECT, 'midh_donation');
        if ($existing) {
            $post_id = $existing->ID;
        } else {
            $post_id = wp_insert_post(array(
                'post_type'   => 'midh_donation',
                'post_title'  => $reference,
                'post_status' => 'publish',
            ));
        }

        if (is_wp_error($post_id) || !$post_id) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Impossible de créer le don dans WordPress.',
            ), 500);
        }

        // Enregistrer les métadonnées du don
        if (!empty($params['donorName'])) {
            update_post_meta($post_id, 'donor_name', sanitize_text_field($params['donorName']));
        }
        if (!empty($params['donorType'])) {
            update_post_meta($post_id, 'donor_type', sanitize_text_field($params['donorType']));
        }
        if (!empty($params['representativeName'])) {
            update_post_meta($post_id, 'representative_name', sanitize_text_field($params['representativeName']));
        }
        if (!empty($params['donorEmail'])) {
            update_post_meta($post_id, 'donor_email', sanitize_email($params['donorEmail']));
        }
        if (!empty($params['donorPhone'])) {
            update_post_meta($post_id, 'donor_phone', sanitize_text_field($params['donorPhone']));
        }
        if (isset($params['amount'])) {
            update_post_meta($post_id, 'donation_amount', sanitize_text_field((string)$params['amount']));
        }
        if (!empty($params['paymentMethod'])) {
            update_post_meta($post_id, 'payment_method', sanitize_text_field($params['paymentMethod']));
        }
        $status = !empty($params['status']) ? sanitize_text_field($params['status']) : 'Validé & Encaissé par la Trésorerie';
        update_post_meta($post_id, 'donation_status', $status);

        return new WP_REST_Response(array(
            'success'   => true,
            'post_id'   => $post_id,
            'reference' => $reference,
            'message'   => 'Don enregistré avec succès dans l\'historique WordPress.',
        ), 200);
    }

    /**
     * Endpoint API REST d'enregistrement d'un abonné : POST /wp-json/midh/v1/newsletter/subscribe
     */
    public function register_newsletter_subscriber_endpoint($request) {
        $email = sanitize_email($request->get_param('email'));
        if (!is_email($email)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Veuillez fournir une adresse e-mail valide.',
            ), 400);
        }

        // Vérification si déjà inscrit
        $existing = get_page_by_title($email, OBJECT, 'midh_subscriber');
        if ($existing) {
            return new WP_REST_Response(array(
                'success'           => true,
                'already_subscribed'=> true,
                'message'           => 'Cette adresse e-mail est déjà inscrite à la lettre d\'information du MIDH.',
                'id'                => $existing->ID,
            ), 200);
        }

        $post_id = wp_insert_post(array(
            'post_type'   => 'midh_subscriber',
            'post_title'  => $email,
            'post_status' => 'publish',
        ));

        if (is_wp_error($post_id)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Erreur technique lors de l\'enregistrement dans WordPress.',
            ), 500);
        }

        update_post_meta($post_id, 'subscription_date', current_time('mysql'));
        update_post_meta($post_id, 'subscriber_status', 'Actif');
        update_post_meta($post_id, 'subscriber_source', 'Site Web MIDH');

        return new WP_REST_Response(array(
            'success'           => true,
            'already_subscribed'=> false,
            'message'           => 'Inscription enregistrée avec succès dans le fichier du MIDH.',
            'id'                => $post_id,
        ), 201);
    }

    /**
     * Endpoint API REST de liste des abonnés : GET /wp-json/midh/v1/newsletter/subscribers
     */
    public function get_subscribers_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_subscriber',
            'post_status'    => array('publish', 'private'),
            'posts_per_page' => 200,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $subscribers = array();
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                $subscribers[] = array(
                    'id'    => $id,
                    'email' => get_the_title(),
                    'date'  => get_post_meta($id, 'subscription_date', true) ?: get_the_date('Y-m-d H:i:s', $id),
                    'status'=> get_post_meta($id, 'subscriber_status', true) ?: 'Actif',
                );
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response(array(
            'success' => true,
            'total'   => count($subscribers),
            'items'   => $subscribers,
        ), 200);
    }

    /**
     * Redirige la prévisualisation WordPress vers le frontend Next.js sur Vercel
     */
    public function filter_headless_preview_link($link, $post) {
        if (!$post) return $link;
        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
        if ($post->post_type === 'post') {
            return esc_url($frontend_base . '/actualites/' . $post->post_name);
        } elseif ($post->post_type === 'midh_partner') {
            return esc_url($frontend_base . '/partenaires/' . $post->post_name);
        } elseif ($post->post_type === 'midh_project') {
            return esc_url($frontend_base . '/nos-actions/' . $post->post_name);
        }
        return $link;
    }

    /**
     * Redirige le permalien des articles classiques vers Vercel
     */
    public function filter_headless_post_link($permalink, $post) {
        if (!$post) return $permalink;
        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
        return esc_url($frontend_base . '/actualites/' . $post->post_name);
    }

    /**
     * Redirige le permalien des CPT (Partenaires, Projets) vers Vercel
     */
    public function filter_headless_post_type_link($post_link, $post) {
        if (!$post) return $post_link;
        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
        if ($post->post_type === 'midh_partner') {
            return esc_url($frontend_base . '/partenaires/' . $post->post_name);
        } elseif ($post->post_type === 'midh_project') {
            return esc_url($frontend_base . '/nos-actions/' . $post->post_name);
        }
        return $post_link;
    }

    /**
     * Personnalise les messages de publication dans WordPress
     * pour que "Voir l'article" pointe vers le frontend Vercel
     */
    public function filter_headless_updated_messages($messages) {
        global $post;
        if (!$post) return $messages;

        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');

        if ($post->post_type === 'post') {
            $view_url = esc_url($frontend_base . '/actualites/' . $post->post_name);
            $view_link = sprintf(' <a href="%s" target="_blank" rel="noopener noreferrer" style="font-weight:600; text-decoration:underline;">%s &rarr;</a>', $view_url, __('Voir l\'article sur Vercel', 'midh-headless'));
            if (isset($messages['post'])) {
                $messages['post'][1] = __('Article mis à jour.', 'midh-headless') . $view_link;
                $messages['post'][6] = __('Article publié.', 'midh-headless') . $view_link;
            }
        } elseif ($post->post_type === 'midh_partner') {
            $view_url = esc_url($frontend_base . '/partenaires/' . $post->post_name);
            $view_link = sprintf(' <a href="%s" target="_blank" rel="noopener noreferrer" style="font-weight:600; text-decoration:underline;">%s &rarr;</a>', $view_url, __('Voir le partenaire sur Vercel', 'midh-headless'));
            $messages['midh_partner'] = array(
                0  => '',
                1  => __('Partenaire mis à jour.', 'midh-headless') . $view_link,
                4  => __('Partenaire mis à jour.', 'midh-headless') . $view_link,
                6  => __('Partenaire publié avec succès.', 'midh-headless') . $view_link,
                7  => __('Partenaire enregistré.', 'midh-headless'),
                8  => __('Partenaire soumis.', 'midh-headless'),
                10 => __('Brouillon du partenaire mis à jour.', 'midh-headless')
            );
        } elseif ($post->post_type === 'midh_project') {
            $view_url = esc_url($frontend_base . '/nos-actions/' . $post->post_name);
            $view_link = sprintf(' <a href="%s" target="_blank" rel="noopener noreferrer" style="font-weight:600; text-decoration:underline;">%s &rarr;</a>', $view_url, __('Voir le projet sur Vercel', 'midh-headless'));
            $messages['midh_project'] = array(
                0  => '',
                1  => __('Projet mis à jour.', 'midh-headless') . $view_link,
                4  => __('Projet mis à jour.', 'midh-headless') . $view_link,
                6  => __('Projet publié avec succès.', 'midh-headless') . $view_link,
                7  => __('Projet enregistré.', 'midh-headless'),
                8  => __('Projet soumis.', 'midh-headless'),
                10 => __('Brouillon du projet mis à jour.', 'midh-headless')
            );
        }

        return $messages;
    }

    /**
     * Remplace le permalien d'exemple dans Gutenberg et Classic Editor
     */
    public function filter_headless_sample_permalink_html($return, $post_id, $new_title, $new_slug, $post) {
        if (!$post) return $return;
        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
        $slug = $new_slug ? $new_slug : $post->post_name;
        
        $target_url = '';
        if ($post->post_type === 'post') {
            $target_url = $frontend_base . '/actualites/' . $slug;
        } elseif ($post->post_type === 'midh_partner') {
            $target_url = $frontend_base . '/partenaires/' . $slug;
        } elseif ($post->post_type === 'midh_project') {
            $target_url = $frontend_base . '/nos-actions/' . $slug;
        }

        if ($target_url) {
            return '<div id="edit-slug-box" class="hide-if-no-js"><strong>' . __('Lien public Vercel :', 'midh-headless') . '</strong> <a href="' . esc_url($target_url) . '" target="_blank" rel="noopener noreferrer" style="color:#006b1f; font-weight:600;">' . esc_html($target_url) . ' <span class="dashicons dashicons-external" style="font-size:16px; vertical-align:middle;"></span></a></div>';
        }
        return $return;
    }

    /**
     * Redirige tout accès direct au frontend WordPress vers le frontend Next.js sur Vercel
     */
    public function redirect_to_frontend_vercel() {
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');

        if (is_singular('post')) {
            global $post;
            wp_redirect($frontend_base . '/actualites/' . $post->post_name, 301);
            exit;
        } elseif (is_singular('midh_partner')) {
            global $post;
            wp_redirect($frontend_base . '/partenaires/' . $post->post_name, 301);
            exit;
        } elseif (is_singular('midh_project')) {
            global $post;
            wp_redirect($frontend_base . '/nos-actions/' . $post->post_name, 301);
            exit;
        } elseif (is_home() || is_front_page()) {
            wp_redirect($frontend_base, 301);
            exit;
        }
    }

    /**
     * Colonnes personnalisées pour la liste des partenaires
     */
    public function customize_partner_columns($columns) {
        $new_columns = array();
        $new_columns['cb'] = $columns['cb'];
        $new_columns['midh_thumb'] = __('Photo / Logo', 'midh-headless');
        $new_columns['title'] = __('Nom du Partenaire', 'midh-headless');
        $new_columns['midh_partner_type'] = __('Type & Statut', 'midh-headless');
        $new_columns['midh_partner_preview'] = __('Lien Frontend Vercel', 'midh-headless');
        $new_columns['date'] = $columns['date'];
        return $new_columns;
    }

    public function render_partner_custom_column($column, $post_id) {
        $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
        $post = get_post($post_id);

        if ($column === 'midh_thumb') {
            if (has_post_thumbnail($post_id)) {
                echo get_the_post_thumbnail($post_id, array(60, 40), array('style' => 'border-radius:6px; object-fit:cover; border:1px solid #ddd; width:60px; height:40px;'));
            } else {
                echo '<span class="dashicons dashicons-businessman" style="font-size:32px; color:#aaa;"></span>';
            }
        } elseif ($column === 'midh_partner_type') {
            $type = get_post_meta($post_id, 'type', true);
            $type_label = get_post_meta($post_id, 'type_label', true);
            $label = !empty($type_label) ? $type_label : ($type === 'bailleur' ? 'Bailleur de Fonds' : ($type === 'societe_civile' ? 'Société Civile' : 'Partenaire Technique'));
            echo '<span class="midh-cat-badge">' . esc_html($label) . '</span>';
        } elseif ($column === 'midh_partner_preview') {
            $slug = $post->post_name;
            $url = esc_url($frontend_base . '/partenaires/' . $slug);
            echo '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" class="button button-small" style="background:#0B3827; color:#fff; border:none; display:inline-flex; align-items:center; gap:4px; padding:2px 8px; font-weight:600;">' . __('Voir sur Vercel', 'midh-headless') . ' <span class="dashicons dashicons-external" style="font-size:14px; margin-top:2px;"></span></a>';
        }
    }

    public function customize_partner_row_actions($actions, $post) {
        if ($post->post_type === 'midh_partner') {
            $frontend_base = rtrim(get_option('midh_frontend_url', 'http://localhost:3000'), '/');
            $preview_url = esc_url($frontend_base . '/partenaires/' . $post->post_name);
            $actions['midh_nextjs_preview'] = '<a href="' . $preview_url . '" target="_blank" rel="noopener noreferrer" style="color:#006b1f; font-weight:600;"><span class="dashicons dashicons-external" style="font-size:14px; vertical-align:middle;"></span> ' . __('Voir sur Vercel', 'midh-headless') . '</a>';
        }
        return $actions;
    }

    // =========================================================================
    // SECTION : GESTION DES CANDIDATURES BÉNÉVOLES (MIDH VOLUNTEERS)
    // =========================================================================

    /**
     * Boîte de métadonnées pour la fiche bénévole
     */
    public function render_volunteer_meta_box($post) {
        wp_nonce_field('midh_volunteer_meta_save', 'midh_volunteer_nonce');

        $nom          = get_post_meta($post->ID, 'volunteer_nom', true);
        $prenom       = get_post_meta($post->ID, 'volunteer_prenom', true);
        $email        = get_post_meta($post->ID, 'volunteer_email', true);
        $phone        = get_post_meta($post->ID, 'volunteer_phone', true);
        $location     = get_post_meta($post->ID, 'volunteer_location', true);
        $domain       = get_post_meta($post->ID, 'volunteer_domain', true);
        $availability = get_post_meta($post->ID, 'volunteer_availability', true);
        $message      = get_post_meta($post->ID, 'volunteer_message', true);
        $status       = get_post_meta($post->ID, 'volunteer_status', true) ?: 'nouveau';
        $notes        = get_post_meta($post->ID, 'volunteer_internal_notes', true);
        $sub_date     = get_post_meta($post->ID, 'submission_date', true) ?: get_the_date('d/m/Y H:i', $post->ID);

        // Nettoyage numéro pour lien WhatsApp
        $clean_phone = preg_replace('/[^0-9]/', '', (string)$phone);
        ?>
        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; padding:12px 0;">
            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">👤 Nom de famille :</label>
                <input type="text" name="midh_vol_nom" value="<?php echo esc_attr($nom); ?>" class="widefat" placeholder="ex: KOUASSI" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">👤 Prénoms :</label>
                <input type="text" name="midh_vol_prenom" value="<?php echo esc_attr($prenom); ?>" class="widefat" placeholder="ex: Jean-Marc" />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📧 Adresse E-mail :</label>
                <input type="email" name="midh_vol_email" value="<?php echo esc_attr($email); ?>" class="widefat" placeholder="ex: candidat@domaine.ci" />
                <?php if (!empty($email)): ?>
                    <p style="margin:4px 0 0; font-size:12px;">
                        <a href="mailto:<?php echo esc_attr($email); ?>" style="color:#005a36; text-decoration:none; font-weight:600;">✉️ Écrire un e-mail au candidat</a>
                    </p>
                <?php endif; ?>
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📱 Téléphone / WhatsApp :</label>
                <input type="text" name="midh_vol_phone" value="<?php echo esc_attr($phone); ?>" class="widefat" placeholder="ex: +225 07 00 00 00 00" />
                <?php if (!empty($clean_phone)): ?>
                    <p style="margin:4px 0 0; font-size:12px;">
                        <a href="https://wa.me/<?php echo esc_attr($clean_phone); ?>" target="_blank" rel="noopener noreferrer" style="color:#16a34a; text-decoration:none; font-weight:600;">💬 Ouvrir dans WhatsApp</a>
                    </p>
                <?php endif; ?>
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📍 Localité / Section régionale :</label>
                <input type="text" name="midh_vol_location" value="<?php echo esc_attr($location); ?>" class="widefat" placeholder="ex: Abidjan (Cocody), Bouaké, Daloa..." />
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">⚖️ Domaine d'intérêt / Compétence :</label>
                <input type="text" name="midh_vol_domain" value="<?php echo esc_attr($domain); ?>" class="widefat" placeholder="ex: Plaidoyer, Clinique juridique, Communication..." />
            </div>

            <div style="grid-column: 1 / -1;">
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">⏱️ Disponibilité indiquée :</label>
                <input type="text" name="midh_vol_availability" value="<?php echo esc_attr($availability); ?>" class="widefat" placeholder="ex: Week-ends / Flexible / Régulièrement en semaine" />
            </div>

            <div style="grid-column: 1 / -1;">
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">💬 Message & Motivation du candidat :</label>
                <textarea name="midh_vol_message" rows="5" class="widefat" style="font-family:monospace; background:#fafafa;"><?php echo esc_textarea($message); ?></textarea>
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">🚦 Statut du traitement de la candidature :</label>
                <select name="midh_vol_status" class="widefat" style="height:36px; font-weight:600;">
                    <option value="nouveau" <?php selected($status, 'nouveau'); ?>>🔵 Nouveau - À contacter</option>
                    <option value="contacte" <?php selected($status, 'contacte'); ?>>🟡 Contacté par le Secrétariat</option>
                    <option value="valide" <?php selected($status, 'valide'); ?>>🟢 Candidature validée & Bénévole actif</option>
                    <option value="archive" <?php selected($status, 'archive'); ?>>⚪ Archivé / Non retenu</option>
                </select>
            </div>

            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📅 Date d'enregistrement :</label>
                <input type="text" readonly value="<?php echo esc_attr($sub_date); ?>" class="widefat" style="background:#f1f5f9; color:#64748b;" />
            </div>

            <div style="grid-column: 1 / -1;">
                <label style="display:block; font-weight:700; margin-bottom:6px; color:#0B3827;">📝 Notes internes du Secrétariat Général (Confidentiel) :</label>
                <textarea name="midh_vol_notes" rows="3" class="widefat" placeholder="Ex: Entretien téléphonique le 12/11/2026. Affecté à la section de Bouaké."><?php echo esc_textarea($notes); ?></textarea>
            </div>
        </div>
        <?php
    }

    /**
     * Sauvegarde de la fiche bénévole
     */
    public function save_midh_volunteer_meta_box($post_id, $post) {
        if (!isset($_POST['midh_volunteer_nonce']) || !wp_verify_nonce($_POST['midh_volunteer_nonce'], 'midh_volunteer_meta_save')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $fields = array(
            'midh_vol_nom'          => 'volunteer_nom',
            'midh_vol_prenom'       => 'volunteer_prenom',
            'midh_vol_email'        => 'volunteer_email',
            'midh_vol_phone'        => 'volunteer_phone',
            'midh_vol_location'     => 'volunteer_location',
            'midh_vol_domain'       => 'volunteer_domain',
            'midh_vol_availability' => 'volunteer_availability',
            'midh_vol_status'       => 'volunteer_status',
        );

        foreach ($fields as $post_key => $meta_key) {
            if (isset($_POST[$post_key])) {
                update_post_meta($post_id, $meta_key, sanitize_text_field($_POST[$post_key]));
            }
        }

        if (isset($_POST['midh_vol_message'])) {
            update_post_meta($post_id, 'volunteer_message', sanitize_textarea_field($_POST['midh_vol_message']));
        }
        if (isset($_POST['midh_vol_notes'])) {
            update_post_meta($post_id, 'volunteer_internal_notes', sanitize_textarea_field($_POST['midh_vol_notes']));
        }
    }

    /**
     * Colonnes personnalisées dans la liste des Bénévoles
     */
    public function customize_volunteer_columns($columns) {
        $new = array();
        if (isset($columns['cb'])) {
            $new['cb'] = $columns['cb'];
        }
        $new['title']           = __('Nom complet du candidat', 'midh-headless');
        $new['vol_contact']     = __('Contact (Email & Téléphone)', 'midh-headless');
        $new['vol_location']    = __('Localité', 'midh-headless');
        $new['vol_domain']      = __('Domaine souhaité', 'midh-headless');
        $new['vol_status']      = __('Statut', 'midh-headless');
        $new['vol_date']        = __('Date de candidature', 'midh-headless');
        return $new;
    }

    public function render_volunteer_custom_column($column, $post_id) {
        if ($column === 'vol_contact') {
            $email = get_post_meta($post_id, 'volunteer_email', true);
            $phone = get_post_meta($post_id, 'volunteer_phone', true);
            $clean_phone = preg_replace('/[^0-9]/', '', $phone);

            echo '<div style="font-size:12.5px; line-height:1.6;">';
            if ($email) {
                echo '<a href="mailto:' . esc_attr($email) . '" style="color:#005a36; font-weight:600; text-decoration:none;">✉️ ' . esc_html($email) . '</a><br>';
            }
            if ($phone) {
                echo '<span style="color:#1e293b; font-weight:600;">📞 ' . esc_html($phone) . '</span> ';
                if ($clean_phone) {
                    echo '<a href="https://wa.me/' . esc_attr($clean_phone) . '" target="_blank" rel="noopener noreferrer" style="color:#16a34a; font-size:11px; font-weight:700; background:#dcfce7; padding:2px 6px; border-radius:4px; text-decoration:none; margin-left:4px;">WhatsApp</a>';
                }
            }
            echo '</div>';
        } elseif ($column === 'vol_location') {
            $loc = get_post_meta($post_id, 'volunteer_location', true) ?: 'Non précisé';
            echo '<span style="font-weight:600; color:#334155;">📍 ' . esc_html($loc) . '</span>';
        } elseif ($column === 'vol_domain') {
            $domain = get_post_meta($post_id, 'volunteer_domain', true) ?: 'Général';
            echo '<span style="display:inline-block; background:#f1f5f9; color:#475569; padding:3px 8px; border-radius:6px; font-size:11.5px; font-weight:600; border:1px solid #e2e8f0;">' . esc_html($domain) . '</span>';
        } elseif ($column === 'vol_status') {
            $status = get_post_meta($post_id, 'volunteer_status', true) ?: 'nouveau';
            $badge_style = 'padding:4px 10px; border-radius:12px; font-size:11.5px; font-weight:700; display:inline-block;';
            if ($status === 'valide') {
                echo '<span style="' . $badge_style . ' background:#dcfce7; color:#166534; border:1px solid #bbf7d0;">🟢 Retenu / Actif</span>';
            } elseif ($status === 'contacte') {
                echo '<span style="' . $badge_style . ' background:#fef9c3; color:#854d0e; border:1px solid #fef08a;">🟡 Contacté</span>';
            } elseif ($status === 'archive') {
                echo '<span style="' . $badge_style . ' background:#f1f5f9; color:#64748b; border:1px solid #e2e8f0;">⚪ Archivé</span>';
            } else {
                echo '<span style="' . $badge_style . ' background:#dbeafe; color:#1e40af; border:1px solid #bfdbfe;">🔵 Nouveau</span>';
            }
        } elseif ($column === 'vol_date') {
            $sub_date = get_post_meta($post_id, 'submission_date', true) ?: get_the_date('d/m/Y H:i', $post_id);
            echo '<span style="font-size:12px; color:#64748b;">' . esc_html($sub_date) . '</span>';
        }
    }

    /**
     * Bouton d'exportation Excel/CSV pour les bénévoles
     */
    public function render_volunteer_export_button($which) {
        $screen = get_current_screen();
        if ($screen && $screen->post_type === 'midh_volunteer' && $which === 'top') {
            $export_url = admin_url('admin-post.php?action=midh_export_volunteers&_wpnonce=' . wp_create_nonce('midh_export_volunteers_nonce'));
            echo '<div class="alignleft actions" style="display:inline-flex; align-items:center; margin-left:10px;">';
            echo '<a href="' . esc_url($export_url) . '" class="button button-primary" style="background:#005a36; border-color:#00462a; font-weight:bold; height:32px; line-height:30px; display:inline-flex; align-items:center; gap:6px; box-shadow:0 2px 4px rgba(0,90,54,0.2);">';
            echo '<span>📥</span> <span>Exporter la liste des Bénévoles (Excel / CSV)</span>';
            echo '</a>';
            echo '</div>';
        }
    }

    /**
     * Traitement du téléchargement CSV des bénévoles
     */
    public function export_volunteers_csv() {
        if (!current_user_can('edit_others_posts')) {
            wp_die(__('Autorisations insuffisantes.', 'midh-headless'), 403);
        }
        check_admin_referer('midh_export_volunteers_nonce');

        $query = new WP_Query(array(
            'post_type'      => 'midh_volunteer',
            'post_status'    => array('publish', 'private'),
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $filename = 'midh-candidatures-benevoles-' . date('Y-m-d_H-i') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo "\xEF\xBB\xBF"; // UTF-8 BOM
        $output = fopen('php://output', 'w');
        fputcsv($output, array('Nom', 'Prénoms', 'Email', 'Téléphone', 'Localité', 'Domaine souhaité', 'Disponibilité', 'Statut', 'Date de soumission', 'Motivation', 'Notes'), ';');

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                fputcsv($output, array(
                    get_post_meta($id, 'volunteer_nom', true),
                    get_post_meta($id, 'volunteer_prenom', true),
                    get_post_meta($id, 'volunteer_email', true),
                    get_post_meta($id, 'volunteer_phone', true),
                    get_post_meta($id, 'volunteer_location', true),
                    get_post_meta($id, 'volunteer_domain', true),
                    get_post_meta($id, 'volunteer_availability', true),
                    get_post_meta($id, 'volunteer_status', true),
                    get_post_meta($id, 'submission_date', true) ?: get_the_date('d/m/Y H:i', $id),
                    get_post_meta($id, 'volunteer_message', true),
                    get_post_meta($id, 'volunteer_internal_notes', true),
                ), ';');
            }
            wp_reset_postdata();
        }
        fclose($output);
        exit;
    }

    /**
     * Endpoint API REST : POST /wp-json/midh/v1/volunteers/submit
     */
    public function register_volunteer_endpoint($request) {
        $nom          = sanitize_text_field($request->get_param('nom'));
        $prenom       = sanitize_text_field($request->get_param('prenom'));
        $email        = sanitize_email($request->get_param('email'));
        $phone        = sanitize_text_field($request->get_param('phone'));
        $location     = sanitize_text_field($request->get_param('location'));
        $domain       = sanitize_text_field($request->get_param('domain'));
        $availability = sanitize_text_field($request->get_param('availability'));
        $message      = sanitize_textarea_field($request->get_param('message'));

        if (empty($nom) || empty($prenom) || !is_email($email)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Veuillez renseigner un nom, un prénom et une adresse e-mail valide.',
            ), 400);
        }

        $title = trim($nom . ' ' . $prenom);
        $post_id = wp_insert_post(array(
            'post_type'   => 'midh_volunteer',
            'post_title'  => $title,
            'post_status' => 'publish',
        ));

        if (is_wp_error($post_id)) {
            return new WP_REST_Response(array(
                'success' => false,
                'message' => 'Erreur technique lors de l\'enregistrement dans WordPress.',
            ), 500);
        }

        update_post_meta($post_id, 'volunteer_nom', $nom);
        update_post_meta($post_id, 'volunteer_prenom', $prenom);
        update_post_meta($post_id, 'volunteer_email', $email);
        update_post_meta($post_id, 'volunteer_phone', $phone);
        update_post_meta($post_id, 'volunteer_location', $location);
        update_post_meta($post_id, 'volunteer_domain', $domain);
        update_post_meta($post_id, 'volunteer_availability', $availability);
        update_post_meta($post_id, 'volunteer_message', $message);
        update_post_meta($post_id, 'volunteer_status', 'nouveau');
        update_post_meta($post_id, 'submission_date', current_time('mysql'));

        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Candidature bénévole enregistrée avec succès dans le fichier du MIDH.',
            'id'      => $post_id,
        ), 201);
    }

    /**
     * Endpoint API REST : GET /wp-json/midh/v1/volunteers/list
     */
    public function get_volunteers_endpoint() {
        $query = new WP_Query(array(
            'post_type'      => 'midh_volunteer',
            'post_status'    => array('publish', 'private'),
            'posts_per_page' => 200,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $volunteers = array();
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $id = get_the_ID();
                $volunteers[] = array(
                    'id'           => $id,
                    'name'         => get_the_title(),
                    'nom'          => get_post_meta($id, 'volunteer_nom', true),
                    'prenom'       => get_post_meta($id, 'volunteer_prenom', true),
                    'email'        => get_post_meta($id, 'volunteer_email', true),
                    'phone'        => get_post_meta($id, 'volunteer_phone', true),
                    'location'     => get_post_meta($id, 'volunteer_location', true),
                    'domain'       => get_post_meta($id, 'volunteer_domain', true),
                    'availability' => get_post_meta($id, 'volunteer_availability', true),
                    'status'       => get_post_meta($id, 'volunteer_status', true) ?: 'nouveau',
                    'date'         => get_post_meta($id, 'submission_date', true) ?: get_the_date('Y-m-d H:i:s', $id),
                );
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response(array(
            'success' => true,
            'total'   => count($volunteers),
            'items'   => $volunteers,
        ), 200);
    }


    // =========================================================================
    // SECTION : DIFFUSION DE NEWSLETTER & CAMPAGNES E-MAILS MIDH
    // =========================================================================

    /**
     * Sous-menu dans Abonnés Newsletter
     */
    public function register_newsletter_campaign_menu() {
        add_submenu_page(
            'edit.php?post_type=midh_subscriber',
            __('Diffuser une Newsletter', 'midh-headless'),
            __('✉️ Diffuser une Newsletter', 'midh-headless'),
            'manage_options',
            'midh-newsletter-broadcast',
            array($this, 'render_newsletter_campaign_page')
        );
    }

    /**
     * Page d'administration pour la diffusion de la Newsletter
     */
    public function render_newsletter_campaign_page() {
        // Compter les abonnés actifs
        $count_obj = wp_count_posts('midh_subscriber'); $subscribers_count = ($count_obj && isset($count_obj->publish)) ? intval($count_obj->publish) : 0;

        // Récupérer les 15 articles récents pour sélection automatique
        $recent_posts = get_posts(array(
            'post_type'      => 'post',
            'posts_per_page' => 15,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        // Récupérer les 10 projets récents
        $recent_projects = get_posts(array(
            'post_type'      => 'midh_project',
            'posts_per_page' => 10,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ));

        $u = wp_get_current_user(); $admin_email = ($u && isset($u->user_email)) ? $u->user_email : get_option('admin_email');
        $campaign_history = get_option('midh_newsletter_campaign_history', array());

        // Traitement des notifications de succès ou d'erreur
        if (isset($_GET['campaign_sent']) && $_GET['campaign_sent'] === '1') {
            $sent_count = intval($_GET['count'] ?? 0);
            $mode = sanitize_text_field($_GET['mode'] ?? '');
            if ($mode === 'test') {
                echo '<div class="notice notice-success is-dismissible" style="padding:14px; border-left:4px solid #16a34a; margin:20px 0;"><p style="font-size:14px; margin:0;"><strong>✅ E-mail de test envoyé avec succès !</strong> Vérifiez votre boîte de réception à l\'adresse : <code>' . esc_html($admin_email) . '</code>.</p></div>';
            } else {
                echo '<div class="notice notice-success is-dismissible" style="padding:14px; border-left:4px solid #005a36; margin:20px 0;"><p style="font-size:14px; margin:0;"><strong>🚀 Félicitations ! Votre newsletter a été diffusée avec succès</strong> auprès de <strong>' . $sent_count . ' abonnés actifs</strong> du MIDH.</p></div>';
            }
        }
        ?>
        <div class="wrap" style="max-width: 1050px;">
            <h1 style="display:flex; align-items:center; gap:10px; color:#0B3827;">
                <span class="dashicons dashicons-email-alt" style="font-size:32px; width:32px; height:32px;"></span>
                <?php _e('Diffuser une Lettre d\'Information (Newsletter MIDH)', 'midh-headless'); ?>
            </h1>
            <p style="font-size:14.5px; color:#475569;">
                Rédigez un message institutionnel ou sélectionnez un article publié pour l'envoyer directement à tous les abonnés inscrits à la newsletter officielle du MIDH.
            </p>

            <!-- Bannière d'état des abonnés -->
            <div style="background:#fff; border:1px solid #cbd5e1; border-left:5px solid #005a36; padding:18px 24px; border-radius:10px; margin:20px 0; display:flex; align-items:center; justify-content:space-between; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <div>
                    <h3 style="margin:0 0 4px 0; color:#0B3827; font-size:16px;">👥 Audience Active de la Newsletter</h3>
                    <p style="margin:0; color:#64748b; font-size:13.5px;">Toutes les adresses e-mails validées via le site web officiel.</p>
                </div>
                <div style="text-align:right;">
                    <span style="font-size:28px; font-weight:800; color:#005a36;"><?php echo intval($subscribers_count); ?></span>
                    <span style="display:block; font-size:12px; font-weight:700; color:#64748b; text-transform:uppercase;">Abonnés enregistrés</span>
                </div>
            </div>

            <!-- Formulaire de composition -->
            <div style="background:#fff; border:1px solid #cbd5e1; border-radius:10px; padding:24px; margin-bottom:30px; box-shadow:0 2px 6px rgba(0,0,0,0.05);">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="midh-campaign-form">
                    <input type="hidden" name="action" value="midh_send_newsletter_campaign" />
                    <?php wp_nonce_field('midh_send_campaign_nonce', 'midh_campaign_nonce'); ?>

                    <!-- Option : Charger un contenu existant -->
                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-bottom:20px;">
                        <label style="display:block; font-weight:700; color:#0B3827; margin-bottom:6px; font-size:13.5px;">
                            ⚡ Option rapide : Insérer automatiquement un article ou un projet récent
                        </label>
                        <select id="midh_preset_selector" style="max-width:100%; width:100%; height:38px; border-radius:6px; border:1px solid #cbd5e1;" onchange="midhApplyPreset(this)">
                            <option value="">-- Choisir un article ou un projet pour pré-remplir le message --</option>
                            <optgroup label="📰 Articles & Actualités récents">
                                <?php foreach ($recent_posts as $p): ?>
                                    <option value="post_<?php echo $p->ID; ?>" 
                                            data-title="<?php echo esc_attr($p->post_title); ?>" 
                                            data-excerpt="<?php $ex = !empty($p->post_excerpt) ? $p->post_excerpt : wp_trim_words($p->post_content, 25); echo esc_attr(wp_strip_all_tags($ex)); ?>"
                                            data-url="<?php echo esc_attr('https://www.midh-ci.org/actualites/' . $p->post_name); ?>">
                                        <?php echo esc_html($p->post_title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="⚖️ Projets & Programmes récents">
                                <?php foreach ($recent_projects as $pr): ?>
                                    <option value="proj_<?php echo $pr->ID; ?>" 
                                            data-title="<?php echo esc_attr($pr->post_title); ?>" 
                                            data-excerpt="<?php $ex = !empty($pr->post_excerpt) ? $pr->post_excerpt : wp_trim_words($pr->post_content, 25); echo esc_attr(wp_strip_all_tags($ex)); ?>"
                                            data-url="<?php echo esc_attr('https://www.midh-ci.org/nos-actions/' . $pr->post_name); ?>">
                                        <?php echo esc_html($pr->post_title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </div>

                    <table class="form-table" role="presentation" style="margin-top:0;">
                        <tr>
                            <th scope="row"><label for="campaign_subject" style="font-weight:700; color:#0B3827;">Objet de l'e-mail *</label></th>
                            <td>
                                <input type="text" name="campaign_subject" id="campaign_subject" class="large-text" required placeholder="ex: [MIDH] Déclaration officielle relative à la protection des libertés publiques" style="height:40px; font-size:15px; font-weight:600;" />
                                <p class="description">Le sujet apparaîtra tel quel dans la boîte de messagerie des abonnés.</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="campaign_headline" style="font-weight:700; color:#0B3827;">Titre principal (En-tête) *</label></th>
                            <td>
                                <input type="text" name="campaign_headline" id="campaign_headline" class="large-text" required placeholder="ex: Mobilisation pour la défense des droits humains en Côte d'Ivoire" style="height:38px; font-size:14px;" />
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="campaign_content" style="font-weight:700; color:#0B3827;">Corps du message *</label></th>
                            <td>
                                <?php
                                $editor_settings = array(
                                    'textarea_name' => 'campaign_content',
                                    'textarea_rows' => 12,
                                    'media_buttons' => true,
                                    'teeny'         => false,
                                    'tinymce'       => true,
                                    'quicktags'     => true,
                                );
                                wp_editor('', 'campaign_content', $editor_settings);
                                ?>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label style="font-weight:700; color:#0B3827;">Bouton d'action (Optionnel)</label></th>
                            <td>
                                <div style="display:flex; gap:12px; flex-wrap:wrap;">
                                    <div style="flex:1; min-width:240px;">
                                        <label style="display:block; font-size:12px; font-weight:600; color:#64748b; margin-bottom:4px;">Texte du bouton :</label>
                                        <input type="text" name="campaign_btn_text" id="campaign_btn_text" class="widefat" placeholder="ex: Lire l'article complet sur le site" />
                                    </div>
                                    <div style="flex:2; min-width:320px;">
                                        <label style="display:block; font-size:12px; font-weight:600; color:#64748b; margin-bottom:4px;">Lien URL de destination :</label>
                                        <input type="url" name="campaign_btn_url" id="campaign_btn_url" class="widefat" placeholder="https://www.midh-ci.org/actualites/..." />
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <div style="border-top:1px solid #e2e8f0; margin-top:24px; padding-top:20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
                        <!-- Mode Test -->
                        <div style="display:flex; align-items:center; gap:8px;">
                            <input type="hidden" name="send_mode" id="send_mode" value="broadcast" />
                            <button type="submit" onclick="document.getElementById('send_mode').value='test';" class="button button-secondary" style="height:40px; font-weight:600; padding:0 16px; display:inline-flex; align-items:center; gap:6px;">
                                <span>👁️</span> <span>M'envoyer un e-mail de test (Aperçu)</span>
                            </button>
                            <span style="color:#64748b; font-size:12px;">Envoi vers <code><?php echo esc_html($admin_email); ?></code></span>
                        </div>

                        <!-- Diffusion Générale -->
                        <div>
                            <button type="submit" onclick="document.getElementById('send_mode').value='broadcast'; return confirm('Attention : vous êtes sur le point d\'envoyer cet e-mail à l\'ensemble des <?php echo intval($subscribers_count); ?> abonnés actifs de la newsletter du MIDH.\n\nConfirmez-vous la diffusion ?');" class="button button-primary" style="background:#005a36; border-color:#00462a; height:42px; font-size:14px; font-weight:700; padding:0 24px; display:inline-flex; align-items:center; gap:8px; box-shadow:0 3px 6px rgba(0,90,54,0.3);">
                                <span>🚀</span> <span>Diffuser à tous les abonnés (<?php echo intval($subscribers_count); ?>)</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Historique des campagnes envoyées -->
            <?php if (!empty($campaign_history)): ?>
                <div style="background:#fff; border:1px solid #cbd5e1; border-radius:10px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                    <h3 style="margin-top:0; color:#0B3827; display:flex; align-items:center; gap:8px;">
                        <span class="dashicons dashicons-backup"></span>
                        Historique des dernières diffusions
                    </h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width:160px;">Date & Heure</th>
                                <th>Objet de la campagne</th>
                                <th style="width:140px;">Destinataires</th>
                                <th style="width:120px;">Statut</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_reverse(array_slice($campaign_history, -10)) as $item): ?>
                                <tr>
                                    <td><?php echo esc_html($item['date'] ?? ''); ?></td>
                                    <td><strong><?php echo esc_html($item['subject'] ?? ''); ?></strong></td>
                                    <td><?php echo intval($item['recipients_count'] ?? 0); ?> abonnés</td>
                                    <td><span style="background:#dcfce7; color:#166534; font-weight:700; padding:2px 8px; border-radius:10px; font-size:11px;">Diffusé</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <script>
        function midhApplyPreset(sel) {
            const opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) return;
            const title = opt.getAttribute('data-title') || '';
            const excerpt = opt.getAttribute('data-excerpt') || '';
            const url = opt.getAttribute('data-url') || '';

            if (title) {
                document.getElementById('campaign_subject').value = '[MIDH] ' + title;
                document.getElementById('campaign_headline').value = title;
            }
            if (url) {
                document.getElementById('campaign_btn_text').value = 'Lire la suite sur le site officiel';
                document.getElementById('campaign_btn_url').value = url;
            }
            if (excerpt && typeof tinyMCE !== 'undefined' && tinyMCE.get('campaign_content')) {
                tinyMCE.get('campaign_content').setContent('<p>' + excerpt + '</p>');
            } else if (excerpt) {
                const textarea = document.getElementById('campaign_content');
                if (textarea) textarea.value = excerpt;
            }
        }
        </script>
        <?php
    }

    /**
     * Traitement de l'envoi de la newsletter
     */
    public function handle_send_newsletter_campaign() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Autorisations insuffisantes.', 'midh-headless'));
        }
        check_admin_referer('midh_send_campaign_nonce', 'midh_campaign_nonce');

        $subject   = sanitize_text_field($_POST['campaign_subject'] ?? '');
        $headline  = sanitize_text_field($_POST['campaign_headline'] ?? '');
        $content   = wp_kses_post($_POST['campaign_content'] ?? '');
        $btn_text  = sanitize_text_field($_POST['campaign_btn_text'] ?? '');
        $btn_url   = esc_url_raw($_POST['campaign_btn_url'] ?? '');
        $send_mode = sanitize_text_field($_POST['send_mode'] ?? 'broadcast');

        if (empty($subject) || empty($content)) {
            wp_die(__('L\'objet et le corps du message sont obligatoires.', 'midh-headless'));
        }

        $html_email = $this->build_midh_email_template($subject, $headline, $content, $btn_text, $btn_url);
        $from_email = get_option('midh_email', 'info@midh-ci.org');
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: Mouvement Ivoirien des Droits Humains (MIDH) <' . $from_email . '>',
            'Reply-To: ' . $from_email,
        );

        if ($send_mode === 'test') {
            $current_user = wp_get_current_user();
            $test_email = $current_user->user_email;
            wp_mail($test_email, '[TEST APERÇU] ' . $subject, $html_email, $headers);

            wp_redirect(admin_url('edit.php?post_type=midh_subscriber&page=midh-newsletter-broadcast&campaign_sent=1&mode=test&count=1'));
            exit;
        }

        // Mode diffusion générale
        $subscribers = get_posts(array(
            'post_type'      => 'midh_subscriber',
            'post_status'    => array('publish'),
            'posts_per_page' => -1,
        ));

        $sent_count = 0;
        foreach ($subscribers as $sub) {
            $email = sanitize_email($sub->post_title);
            if (is_email($email)) {
                wp_mail($email, $subject, $html_email, $headers);
                $sent_count++;
            }
        }

        // Enregistrer dans l'historique
        $history = get_option('midh_newsletter_campaign_history', array());
        $history[] = array(
            'date'             => current_time('d/m/Y H:i'),
            'subject'          => $subject,
            'recipients_count' => $sent_count,
        );
        update_option('midh_newsletter_campaign_history', array_slice($history, -30));

        wp_redirect(admin_url('edit.php?post_type=midh_subscriber&page=midh-newsletter-broadcast&campaign_sent=1&mode=broadcast&count=' . $sent_count));
        exit;
    }

    /**
     * Gabarit HTML officiel MIDH pour les e-mails de Newsletter
     */
    public function build_midh_email_template($subject, $headline, $content, $btn_text = '', $btn_url = '') {
        $site_url = 'https://www.midh-ci.org';
        $contact_email = get_option('midh_email', 'info@midh-ci.org');
        $phone = get_option('midh_phone', '+225 01 01 49 87 39');

        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="fr">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html($subject); ?></title>
        </head>
        <body style="margin:0; padding:0; background-color:#F4F6F5; font-family:'Segoe UI', Arial, sans-serif; color:#1e293b; line-height:1.6;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F4F6F5; padding:30px 10px;">
                <tr>
                    <td align="center">
                        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 4px 12px rgba(0,0,0,0.06); max-width:600px; width:100%;">
                            <!-- En-tête officiel Vert Républicain -->
                            <tr>
                                <td style="background-color:#0B3827; padding:28px 30px; text-align:center;">
                                    <div style="color:#ffffff; font-size:18px; font-weight:800; letter-spacing:1px; text-transform:uppercase;">
                                        Mouvement Ivoirien des Droits Humains
                                    </div>
                                    <div style="color:#d1fae5; font-size:12px; font-weight:500; margin-top:4px; letter-spacing:0.5px;">
                                        Organisation Non Gouvernementale fondée le 8 octobre 2000
                                    </div>
                                </td>
                            </tr>

                            <!-- Liseré décoratif Or Ivoirien -->
                            <tr>
                                <td style="background-color:#D97706; height:4px; font-size:0; line-height:0;">&nbsp;</td>
                            </tr>

                            <!-- Corps du message -->
                            <tr>
                                <td style="padding:32px 30px;">
                                    <?php if (!empty($headline)): ?>
                                        <h1 style="color:#0B3827; font-size:20px; font-weight:700; margin:0 0 18px 0; line-height:1.4;">
                                            <?php echo esc_html($headline); ?>
                                        </h1>
                                    <?php endif; ?>

                                    <div style="color:#334155; font-size:15px; line-height:1.7;">
                                        <?php echo wpautop($content); ?>
                                    </div>

                                    <?php if (!empty($btn_text) && !empty($btn_url)): ?>
                                        <div style="text-align:center; margin:32px 0 16px 0;">
                                            <a href="<?php echo esc_url($btn_url); ?>" target="_blank" style="display:inline-block; background-color:#138A2E; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none; padding:13px 28px; border-radius:8px; box-shadow:0 3px 6px rgba(19,138,46,0.3);">
                                                <?php echo esc_html($btn_text); ?> &rarr;
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>

                            <!-- Pied de page officiel -->
                            <tr>
                                <td style="background-color:#072419; color:#94a3b8; padding:24px 30px; font-size:12px; line-height:1.6; text-align:center; border-top:1px solid #134e35;">
                                    <div style="color:#ffffff; font-weight:700; font-size:13px; margin-bottom:4px;">
                                        Siège National du MIDH
                                    </div>
                                    <div>Abidjan, Cocody Angré, Carrefour les Oscars | Tél : <?php echo esc_html($phone); ?></div>
                                    <div style="margin-top:2px;">E-mail : <a href="mailto:<?php echo esc_attr($contact_email); ?>" style="color:#34d399; text-decoration:none;"><?php echo esc_html($contact_email); ?></a> | Site : <a href="<?php echo esc_url($site_url); ?>" style="color:#34d399; text-decoration:none;">www.midh-ci.org</a></div>
                                    <div style="margin-top:16px; padding-top:14px; border-top:1px solid rgba(255,255,255,0.1); color:#64748b; font-size:11px;">
                                        Vous recevez cet e-mail car vous êtes inscrit(e) à la lettre d'information officielle du MIDH.<br>
                                        Pour toute demande de désinscription, vous pouvez répondre directement à ce message avec la mention « Désinscription ».
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

}

endif;

if (!function_exists('midh_headless_core_init')) {
    function midh_headless_core_init() {
        static $instance = null;
        if (null === $instance) {
            $instance = new MIDH_Headless_Core();
        }
        return $instance;
    }
    midh_headless_core_init();
}


