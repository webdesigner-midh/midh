<?php
/**
 * Plugin Name: MIDH AI
 * Plugin URI: https://midh-ci.org
 * Description: Assistant d'intelligence artificielle officiel du Mouvement Ivoirien des Droits Humains (MIDH). Assistant éditorial pour la rédaction d'articles et projets dans Gutenberg (Google Gemini), et moteur de connaissances pour le chatbot citoyen.
 * Version: 1.2.2
 * Author: MIDH Tech & Architecture
 * Author URI: https://midh-ci.org
 * License: GPL-2.0+
 * Text Domain: midh-ai
 */

if (!defined('ABSPATH')) {
    exit; // Sécurité : empêcher l'accès direct
}

if (!class_exists('MIDH_AI_Plugin')) :

class MIDH_AI_Plugin {

    const OPTION_API_KEY = 'midh_ai_gemini_api_key';
    const OPTION_MODEL   = 'midh_ai_gemini_model';
    const OPTION_PROMPT  = 'midh_ai_system_prompt';

    public function __construct() {
        // Enregistrement du menu d'administration
        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));

        // Endpoints REST API
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // Intégration de l'assistant dans l'éditeur Gutenberg
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('add_meta_boxes', array($this, 'register_editor_meta_box'));

        // Styles de l'interface admin
        add_action('admin_head', array($this, 'render_admin_inline_styles'));
    }

    /**
     * Enregistre le menu d'administration MIDH AI
     */
    public function register_admin_menu() {
        add_menu_page(
            'MIDH AI — Intelligence Artificielle',
            'MIDH AI',
            'manage_options',
            'midh-ai',
            array($this, 'render_admin_page'),
            'dashicons-superhero',
            26
        );
    }

    /**
     * Enregistre les réglages du plugin
     */
    public function register_settings() {
        register_setting('midh_ai_settings_group', self::OPTION_API_KEY, array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '',
        ));

        register_setting('midh_ai_settings_group', self::OPTION_MODEL, array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'gemini-3.5-flash-lite',
        ));

        register_setting('midh_ai_settings_group', self::OPTION_PROMPT, array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'default' => $this->get_default_system_prompt(),
        ));
    }

    /**
     * Prompt système par défaut calibré pour le MIDH
     */
    private function get_default_system_prompt() {
        return "Tu es l'assistant de rédaction officiel du Mouvement Ivoirien des Droits Humains (MIDH), une ONG fondée le 8 octobre 2000 en Côte d'Ivoire.
Ton ton est rigoureux, institutionnel, juridique, factuel et bienveillant.
Tu défends les valeurs universelles des droits humains, l'État de droit, la transparence et la dignité humaine.
Rédige toujours en français avec un vocabulaire soigné, structuré avec des sous-titres, et adapté à la publication sur le portail officiel du MIDH.";
    }

    /**
     * Enregistre les routes REST API
     */
    public function register_rest_routes() {
        // Route de génération pour l'éditeur Gutenberg (sécurisée par permissions rédacteur)
        register_rest_route('midh-ai/v1', '/generate', array(
            'methods'  => 'POST',
            'callback' => array($this, 'handle_editorial_generation'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
        ));

        // Route de chat public pour la bulle flottante du site
        register_rest_route('midh-ai/v1', '/chat', array(
            'methods'  => 'POST',
            'callback' => array($this, 'handle_public_chat'),
            'permission_callback' => '__return_true',
        ));

        // Route de consultation de statut de l'IA (publique pour le frontend Next.js)
        register_rest_route('midh-ai/v1', '/status', array(
            'methods'  => 'GET',
            'callback' => function() {
                $has_key = !empty(get_option(self::OPTION_API_KEY)) || defined('GEMINI_API_KEY');
                return new WP_REST_Response(array(
                    'active'  => true,
                    'has_key' => $has_key,
                    'model'   => $this->resolve_active_model(),
                    'version' => '1.2.2',
                ), 200);
            },
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * Résout un modèle Gemini actif (migre automatiquement les anciens modèles retirés)
     */
    private function resolve_active_model() {
        $saved = trim((string) get_option(self::OPTION_MODEL, 'gemini-3.5-flash-lite'));
        $deprecated = array(
            '',
            'gemini-1.5-flash',
            'gemini-1.5-flash-latest',
            'gemini-1.5-pro',
            'gemini-1.5-pro-latest',
            'gemini-2.0-flash',
            'gemini-2.0-flash-exp',
            'gemini-pro',
        );
        if (in_array($saved, $deprecated, true)) {
            return 'gemini-3.5-flash-lite';
        }
        return $saved;
    }

    /**
     * Appelle Google Gemini API avec fallback automatique sur les modèles stables
     */
    private function call_gemini_with_fallback($api_key, $system_prompt, $contents, $max_tokens = 1024, $timeout = 25, $fast_mode = false) {
        $primary = $this->resolve_active_model();
        if ($fast_mode) {
            // Pour le chat public : toujours privilégier le modèle rapide afin d'éviter tout timeout PHP/Next.js
            $candidates = array_values(array_unique(array(
                'gemini-3.5-flash-lite',
                'gemini-2.5-flash',
                'gemini-3.6-flash',
                $primary,
            )));
            $attempt_timeout = min((int) $timeout, 10);
        } else {
            $candidates = array_values(array_unique(array(
                $primary,
                'gemini-3.5-flash-lite',
                'gemini-2.5-flash',
                'gemini-3.6-flash',
                'gemini-3.8-flash',
            )));
            $attempt_timeout = min((int) $timeout, 25);
        }

        $last_status = 500;
        $last_error  = 'Réponse inattendue de Gemini API.';

        foreach ($candidates as $model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode(trim($api_key));

            $body = array(
                'systemInstruction' => array(
                    'parts' => array(
                        array('text' => $system_prompt)
                    )
                ),
                'contents' => $contents,
                'generationConfig' => array(
                    'temperature'     => 0.4,
                    'maxOutputTokens' => $max_tokens,
                )
            );

            $response = wp_remote_post($url, array(
                'headers' => array('Content-Type' => 'application/json'),
                'body'    => wp_json_encode($body),
                'timeout' => $attempt_timeout,
            ));

            if (is_wp_error($response)) {
                $last_status = 500;
                $last_error  = $response->get_error_message();
                continue;
            }

            $status_code = (int) wp_remote_retrieve_response_code($response);
            $res_body    = json_decode(wp_remote_retrieve_body($response), true);

            if ($status_code === 200 && isset($res_body['candidates'][0]['content']['parts'])) {
                $parts_text = '';
                foreach ($res_body['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['text'])) {
                        $parts_text .= $part['text'];
                    }
                }
                $parts_text = trim($parts_text);
                if (!empty($parts_text)) {
                    return array(
                        'success' => true,
                        'text'    => $parts_text,
                        'model'   => $model,
                    );
                }
            }

            $last_status = $status_code > 0 ? $status_code : 500;
            $last_error  = isset($res_body['error']['message']) ? $res_body['error']['message'] : 'Erreur HTTP ' . $last_status . ' sur le modèle ' . $model;
        }

        return new WP_Error('gemini_api_error', $last_error, array('status' => $last_status));
    }

    /**
     * Traite les requêtes de génération éditoriale via Google Gemini
     */
    public function handle_editorial_generation($request) {
        $params = $request->get_json_params();
        $action = isset($params['action']) ? sanitize_text_field($params['action']) : 'draft';
        $input_text = isset($params['text']) ? sanitize_textarea_field($params['text']) : '';
        $post_title = isset($params['title']) ? sanitize_text_field($params['title']) : '';

        if (empty($input_text) && empty($post_title)) {
            return new WP_Error('missing_input', 'Veuillez fournir des notes, un sujet ou un texte à analyser.', array('status' => 400));
        }

        $api_key = trim((string) get_option(self::OPTION_API_KEY));
        if (defined('GEMINI_API_KEY') && !empty(GEMINI_API_KEY)) {
            $api_key = trim((string) GEMINI_API_KEY);
        }

        if (empty($api_key)) {
            return new WP_Error('missing_key', 'Clé API Gemini non configurée. Rendez-vous dans le menu MIDH AI pour renseigner votre clé Google AI Studio.', array('status' => 500));
        }

        $system_prompt = get_option(self::OPTION_PROMPT, $this->get_default_system_prompt());

        // Construction du prompt spécifique selon l'action
        switch ($action) {
            case 'titles':
                $user_prompt = "Propose 5 titres percutants, professionnels et journalistiques pour un article dont le sujet est : \n\nTitre provisoire : {$post_title}\nContenu ou notes : {$input_text}\n\nFormat : liste à puces numérotée, uniquement les titres sans fioritures.";
                break;

            case 'excerpt':
                $user_prompt = "Rédige un chapeau / résumé d'accroche captivant et rigoureux (entre 2 et 3 phrases maximum) pour cet article du MIDH : \n\nTitre : {$post_title}\nTexte : {$input_text}";
                break;

            case 'proofread':
                $user_prompt = "Corrige l'orthographe, la syntaxe et sublime le style rédactionnel de ce texte pour lui donner le ton officiel du MIDH (droits humains, rigueur juridique, clarté) tout en conservant scrupuleusement les faits : \n\n{$input_text}";
                break;

            case 'draft':
            default:
                $user_prompt = "À partir des notes et informations brutes suivantes, rédige un article complet, rigoureux et bien structuré (avec titre principal, sous-titres h2/h3 et paragraphes fluides) pour le portail d'actualités du MIDH : \n\nTitre ou thème : {$post_title}\nNotes brutes : {$input_text}";
                break;
        }

        $contents = array(
            array(
                'role'  => 'user',
                'parts' => array(array('text' => $user_prompt))
            )
        );

        $result = $this->call_gemini_with_fallback($api_key, $system_prompt, $contents, 2048, 25, false);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'action'  => $action,
            'model'   => $result['model'],
            'result'  => $result['text'],
        ), 200);
    }

    /**
     * Traite les requêtes de chat citoyen pour la bulle flottante du site public
     */
    public function handle_public_chat($request) {
        $params = $request->get_json_params();
        $user_message = isset($params['message']) ? sanitize_text_field($params['message']) : '';
        $history = isset($params['history']) && is_array($params['history']) ? $params['history'] : array();

        if (empty($user_message)) {
            return new WP_Error('empty_message', 'Message vide.', array('status' => 400));
        }

        $api_key = trim((string) get_option(self::OPTION_API_KEY));
        if (defined('GEMINI_API_KEY') && !empty(GEMINI_API_KEY)) {
            $api_key = trim((string) GEMINI_API_KEY);
        }

        if (empty($api_key)) {
            return new WP_Error('missing_key', 'Clé API Gemini non configurée dans WordPress.', array('status' => 500));
        }

        $system_knowledge = "Tu es MIDH AI, l'assistant virtuel officiel du Mouvement Ivoirien des Droits Humains (MIDH).
Informations certifiées :
- Nature : ONG laïque, indépendante et apolitique fondée le 8 octobre 2000 en Côte d'Ivoire.
- Gouvernance : Me COULIBALY Brahima (Président du Conseil d'Administration, Avocat au Barreau), DAHOU Amadou (Secrétaire Général), OUATTARA Dousso (Trésorier Général), BAKAYOKO Falikou (Trésorier Général Adjoint).
- Siège : Abidjan, Cocody Angré, Carrefour les Oscars.
- Téléphone & Urgence : +225 01 01 49 87 39. Email : info@midh-ci.org.
- 14 domaines d'action : Élections, Bonne gouvernance, Éducation, Santé, Lutte contre la corruption, Violences basées sur le genre (VBG), Environnement, Sécurité des défenseur·es, Jeunesse, Autonomisation des femmes, Protection de l'enfance, Formation professionnelle, État de droit, Cohésion sociale.
- Missions : Assistance juridique gratuite aux victimes, parajuristes, cliniques juridiques mobiles.
- Dons : /don (Wave, Orange Money, MTN, Moov, Carte bancaire). Bénévolat : /benevolat.
Directives : Réponds toujours de manière courtoise, concise, chaleureuse et rigoureuse en français. Reste strictement dans le cadre des missions du MIDH et des droits humains.";

        $contents = array();
        $recent = array_slice($history, -6);
        foreach ($recent as $item) {
            if (isset($item['content']) && trim((string) $item['content']) !== '') {
                $role = (isset($item['role']) && $item['role'] === 'assistant') ? 'model' : 'user';
                if (empty($contents) && $role === 'model') {
                    continue;
                }
                $text = sanitize_textarea_field($item['content']);
                $last_idx = count($contents) - 1;
                if ($last_idx >= 0 && $contents[$last_idx]['role'] === $role) {
                    $contents[$last_idx]['parts'][0]['text'] .= "\n\n" . $text;
                } else {
                    $contents[] = array(
                        'role'  => $role,
                        'parts' => array(array('text' => $text))
                    );
                }
            }
        }

        // Ajout du message actuel si différent du dernier tour user
        $last_idx = count($contents) - 1;
        if ($last_idx < 0 || $contents[$last_idx]['role'] !== 'user' || $contents[$last_idx]['parts'][0]['text'] !== $user_message) {
            if ($last_idx >= 0 && $contents[$last_idx]['role'] === 'user') {
                $contents[$last_idx]['parts'][0]['text'] .= "\n\n" . $user_message;
            } else {
                $contents[] = array(
                    'role'  => 'user',
                    'parts' => array(array('text' => $user_message))
                );
            }
        }

        $result = $this->call_gemini_with_fallback($api_key, $system_knowledge, $contents, 800, 10, true);
        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response(array(
            'success' => true,
            'reply'   => $result['text'],
            'model'   => $result['model'],
            'source'  => 'gemini_via_wordpress',
        ), 200);
    }

    /**
     * Meta box dans l'écran de rédaction d'article (Gutenberg / Classic)
     */
    public function register_editor_meta_box() {
        $screens = array('post', 'midh_project');
        foreach ($screens as $screen) {
            add_meta_box(
                'midh_ai_assistant_box',
                '✨ MIDH AI — Assistant Éditorial Intelligent',
                array($this, 'render_editor_meta_box_content'),
                $screen,
                'side',
                'high'
            );
        }
    }

    /**
     * Rendu HTML de la Meta Box latérale d'aide à la rédaction
     */
    public function render_editor_meta_box_content($post) {
        $nonce = wp_create_nonce('wp_rest');
        ?>
        <div id="midh-ai-sidebar-container" style="font-family: inherit; font-size: 13px;">
            <div style="background: linear-gradient(135deg, #0B3827, #0F7326); color: white; padding: 12px; border-radius: 8px; margin-bottom: 12px;">
                <div style="font-weight: bold; font-size: 13px; display: flex; align-items: center; gap: 6px;">
                    <span>🤖</span> <span>Assistant de Rédaction MIDH</span>
                </div>
                <div style="font-size: 11px; opacity: 0.9; margin-top: 4px;">
                    Générez, corrigez et enrichissez vos articles aux normes de l'ONG.
                </div>
            </div>

            <div style="margin-bottom: 10px;">
                <label style="font-weight: 600; display: block; margin-bottom: 4px; font-size: 12px;">Notes brutes ou texte cible :</label>
                <textarea id="midh_ai_input_text" rows="4" style="width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px; font-size: 12px;" placeholder="Ex: Mission du MIDH à Bouaké le 15 novembre. 35 personnes formées sur les VBG..."></textarea>
            </div>

            <div style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 12px;">
                <button type="button" class="button button-primary" onclick="midhAIGenerate('draft')" style="background: #0B3827; border-color: #0B3827; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 4px;">
                    <span>📝</span> <span>Générer un premier jet complet</span>
                </button>
                <button type="button" class="button" onclick="midhAIGenerate('excerpt')" style="font-weight: 500;">
                    <span>📌</span> <span>Générer le chapeau (résumé)</span>
                </button>
                <button type="button" class="button" onclick="midhAIGenerate('titles')" style="font-weight: 500;">
                    <span>💡</span> <span>Proposer 5 titres percutants</span>
                </button>
                <button type="button" class="button" onclick="midhAIGenerate('proofread')" style="font-weight: 500;">
                    <span>⚖️</span> <span>Corriger le style juridique &amp; ton</span>
                </button>
            </div>

            <div id="midh_ai_loading" style="display: none; padding: 10px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; text-align: center; color: #065f46; font-weight: 600; font-size: 12px;">
                ⏳ Réflexion de MIDH AI en cours...
            </div>

            <div id="midh_ai_result_box" style="display: none; margin-top: 10px; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <strong style="font-size: 12px; color: #0B3827;">Résultat généré :</strong>
                    <button type="button" class="button button-small" onclick="midhAICopyResult()">Copier</button>
                </div>
                <textarea id="midh_ai_result_text" rows="8" style="width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px; font-size: 11px; font-family: monospace;"></textarea>
                <button type="button" class="button button-secondary" onclick="midhAIInsertIntoEditor()" style="width: 100%; margin-top: 6px; font-weight: 600;">
                    📥 Insérer dans l'article
                </button>
            </div>
        </div>

        <script>
        function midhAIGenerate(action) {
            var input = document.getElementById('midh_ai_input_text').value;
            var titleInput = document.querySelector('input[name="post_title"]') || document.querySelector('.editor-post-title__input');
            var title = titleInput ? (titleInput.value || titleInput.innerText || '') : '';

            var loading = document.getElementById('midh_ai_loading');
            var resultBox = document.getElementById('midh_ai_result_box');
            var resultText = document.getElementById('midh_ai_result_text');

            loading.style.display = 'block';
            resultBox.style.display = 'none';

            fetch('/wp-json/midh-ai/v1/generate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': '<?php echo esc_js($nonce); ?>'
                },
                body: JSON.stringify({
                    action: action,
                    text: input,
                    title: title
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                loading.style.display = 'none';
                if (data.success && data.result) {
                    resultText.value = data.result;
                    resultBox.style.display = 'block';
                } else {
                    alert('Erreur MIDH AI : ' + (data.message || 'Impossible de générer le contenu.'));
                }
            })
            .catch(function(err) {
                loading.style.display = 'none';
                alert('Erreur réseau MIDH AI : ' + err.message);
            });
        }

        function midhAICopyResult() {
            var text = document.getElementById('midh_ai_result_text');
            text.select();
            document.execCommand('copy');
            alert('Copié dans le presse-papiers !');
        }

        function midhAIInsertIntoEditor() {
            var text = document.getElementById('midh_ai_result_text').value;
            if (!text) return;

            // Compatibilité Gutenberg Block Editor
            if (window.wp && window.wp.data && window.wp.blocks) {
                var blocks = window.wp.blocks.createBlock('core/paragraph', { content: text.replace(/\n\n/g, '<br><br>') });
                window.wp.data.dispatch('core/block-editor').insertBlocks(blocks);
                alert('Inséré avec succès dans Gutenberg !');
                return;
            }

            // Compatibilité Classic Editor
            if (typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor && !tinyMCE.activeEditor.isHidden()) {
                tinyMCE.activeEditor.insertContent('<p>' + text.replace(/\n\n/g, '</p><p>') + '</p>');
                alert('Inséré dans l\'éditeur !');
                return;
            }

            midhAICopyResult();
        }
        </script>
        <?php
    }

    /**
     * Page de réglages de MIDH AI
     */
    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Accès refusé.');
        }

        $current_key = get_option(self::OPTION_API_KEY, '');
        $is_defined_in_config = defined('GEMINI_API_KEY') && !empty(GEMINI_API_KEY);
        $current_model = $this->resolve_active_model();
        $current_prompt = get_option(self::OPTION_PROMPT, $this->get_default_system_prompt());
        ?>
        <div class="wrap" style="max-width: 900px;">
            <div style="display: flex; align-items: center; gap: 12px; margin-top: 20px; margin-bottom: 20px;">
                <div style="width: 48px; height: 48px; border-radius: 12px; background: linear-gradient(135deg, #0B3827, #0F7326); color: white; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                    🤖
                </div>
                <div>
                    <h1 style="margin: 0; font-size: 24px; font-weight: 700; color: #0B3827;">MIDH AI — Configuration de l'Intelligence Artificielle</h1>
                    <p style="margin: 4px 0 0 0; color: #64748b; font-size: 13px;">Assistant de rédaction éditorial Google Gemini &amp; Base de connaissances de l'ONG</p>
                </div>
            </div>

            <?php if (isset($_GET['settings-updated']) && $_GET['settings-updated']) : ?>
                <div class="notice notice-success is-dismissible" style="border-left-color: #0F7326;">
                    <p><strong>Paramètres MIDH AI enregistrés avec succès.</strong></p>
                </div>
            <?php endif; ?>

            <div style="background: white; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-bottom: 24px;">
                <div style="display: flex; align-items: center; justify-content: space-between; padding-bottom: 16px; border-bottom: 1px solid #f1f5f9; margin-bottom: 20px;">
                    <div style="font-size: 15px; font-weight: 600; color: #1e293b;">État de la connexion Gemini</div>
                    <?php if ($is_defined_in_config || !empty($current_key)) : ?>
                        <span style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 9999px; background: #ecfdf5; color: #065f46; font-size: 12px; font-weight: 600;">
                            <span style="width: 8px; height: 8px; border-radius: 50%; background: #10b981;"></span>
                            Prêt &amp; Connecté
                        </span>
                    <?php else : ?>
                        <span style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 9999px; background: #fef2f2; color: #991b1b; font-size: 12px; font-weight: 600;">
                            <span style="width: 8px; height: 8px; border-radius: 50%; background: #ef4444;"></span>
                            Clé API Requise
                        </span>
                    <?php endif; ?>
                </div>

                <form method="post" action="options.php">
                    <?php settings_fields('midh_ai_settings_group'); ?>

                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(self::OPTION_API_KEY); ?>">Clé API Google Gemini</label>
                            </th>
                            <td>
                                <?php if ($is_defined_in_config) : ?>
                                    <input type="text" value="•••••••••••••••• (Définie dans wp-config.php)" class="regular-text" disabled />
                                    <p class="description" style="color: #065f46;">La constante <code>GEMINI_API_KEY</code> est définie dans <code>wp-config.php</code> pour une sécurité maximale.</p>
                                <?php else : ?>
                                    <input type="password" id="<?php echo esc_attr(self::OPTION_API_KEY); ?>" name="<?php echo esc_attr(self::OPTION_API_KEY); ?>" value="<?php echo esc_attr($current_key); ?>" class="regular-text" placeholder="AIzaSy..." />
                                    <p class="description">Obtenue gratuitement depuis votre compte <a href="https://aistudio.google.com" target="_blank" rel="noopener">Google AI Studio</a>.</p>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(self::OPTION_MODEL); ?>">Modèle d'IA</label>
                            </th>
                            <td>
                                <select id="<?php echo esc_attr(self::OPTION_MODEL); ?>" name="<?php echo esc_attr(self::OPTION_MODEL); ?>">
                                    <option value="gemini-3.5-flash-lite" <?php selected($current_model, 'gemini-3.5-flash-lite'); ?>>Gemini 3.5 Flash-Lite (Recommandé : ultra-rapide &amp; actif)</option>
                                    <option value="gemini-3.8-flash" <?php selected($current_model, 'gemini-3.8-flash'); ?>>Gemini 3.8 Flash (Raisonnement approfondi)</option>
                                    <option value="gemini-3.6-flash" <?php selected($current_model, 'gemini-3.6-flash'); ?>>Gemini 3.6 Flash (Rédaction avancée)</option>
                                    <option value="gemini-2.5-flash" <?php selected($current_model, 'gemini-2.5-flash'); ?>>Gemini 2.5 Flash (Compatibilité)</option>
                                </select>
                                <p class="description">Le modèle <code>gemini-3.5-flash-lite</code> est recommandé pour des réponses quasi instantanées (bascule automatique en secours si besoin).</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(self::OPTION_PROMPT); ?>">Prompt Système (Ton de l'ONG)</label>
                            </th>
                            <td>
                                <textarea id="<?php echo esc_attr(self::OPTION_PROMPT); ?>" name="<?php echo esc_attr(self::OPTION_PROMPT); ?>" rows="6" class="large-text"><?php echo esc_textarea($current_prompt); ?></textarea>
                                <p class="description">Définit les règles de ton, le vocabulaire juridique et la neutralité institutionnelle imposés à l'IA pour chaque génération.</p>
                            </td>
                        </tr>
                    </table>

                    <?php submit_button('Enregistrer la configuration MIDH AI'); ?>
                </form>
            </div>
        </div>
        <?php
    }

    public function render_admin_inline_styles() {
        echo '<style>
            #toplevel_page_midh-ai .wp-menu-image:before { color: #10b981 !important; }
            #midh-ai-sidebar-container button:hover { opacity: 0.95; }
        </style>';
    }

    public function enqueue_editor_assets() {
        // Enregistre les styles/scripts légers pour Gutenberg si nécessaire
    }
}

endif;

if (!function_exists('midh_ai_init')) {
    function midh_ai_init() {
        static $instance = null;
        if (null === $instance) {
            $instance = new MIDH_AI_Plugin();
        }
        return $instance;
    }
    midh_ai_init();
}
