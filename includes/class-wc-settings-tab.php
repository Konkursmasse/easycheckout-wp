<?php
/**
 * EasyCheckout – WooCommerce-Einstellungs-Tab mit Sektionen.
 *
 * Bündelt ALLE EasyCheckout-Einstellungen unter WooCommerce -> Einstellungen
 * -> EasyCheckout:
 *   - Zahlung & Kasse (Standard-Sektion): die Gateway-Einstellungen
 *   - Design:   Logo, Farben, Radius, Schrift (Option easycheckout_design;
 *               Primärfarbe wird zusätzlich in die Gateway-brand_color gespiegelt)
 *   - Shop:     Firmendaten (Option easycheckout_company)
 *   - Rechnung: Bankverbindung + Zahlungsfrist + Fußtext (easycheckout_bank /
 *               easycheckout_invoice)
 *   - E-Mails:  Absender + Vorlage der Bestellbestätigung mit Platzhaltern
 *               (Option easycheckout_emails)
 *
 * Die Optionen sind dieselben, die das native Dashboard und die Kassen-Renderer
 * bereits lesen — beide UIs bleiben austauschbar.
 *
 * @package EasyCheckout
 */

namespace EasyCheckout;

defined('ABSPATH') || exit;

class WC_Settings_Tab {

    const TAB = 'easycheckout';

    public function __construct() {
        add_filter('woocommerce_settings_tabs_array', [$this, 'add_tab'], 60);
        add_filter('woocommerce_get_sections_' . self::TAB, [$this, 'sections']);
        add_action('woocommerce_settings_tabs_' . self::TAB, [$this, 'output']);
        add_action('woocommerce_update_options_' . self::TAB, [$this, 'save']);
        // Eigener Feldtyp: Bild-Auswahl über die Mediathek.
        add_action('woocommerce_admin_field_easycheckout_media', [$this, 'field_media']);
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue_media']);
    }

    public function add_tab($tabs) {
        $tabs[self::TAB] = __('EasyCheckout', 'checkando');
        return $tabs;
    }

    public function sections($sections) {
        return [
            ''        => __('Zahlung & Kasse', 'checkando'),
            'design'  => __('Design', 'checkando'),
            'shop'    => __('Shop & Firma', 'checkando'),
            'invoice' => __('Rechnung', 'checkando'),
            'emails'  => __('E-Mails', 'checkando'),
        ];
    }

    /** Felddefinitionen je Sektion (WooCommerce-Settings-API, Array-Options-IDs). */
    private function fields($section) {
        switch ($section) {
            case 'design':
                return [
                    ['type' => 'title', 'id' => 'ec_design_t', 'title' => __('Checkout-Design', 'checkando'),
                     'desc' => __('Applies to the native checkout, shortcode checkouts and the order confirmation. For further customisation, use the WordPress CSS editor (Customizer or Site Editor).', 'checkando')],
                    ['type' => 'easycheckout_media', 'id' => 'easycheckout_design[logoUrl]',
                     'title' => __('Logo', 'checkando'),
                     'desc' => __('Used at the top of the checkout and in order emails (sender name).', 'checkando')],
                    ['type' => 'color', 'id' => 'easycheckout_design[primary]', 'title' => __('Primary colour', 'checkando'),
                     'desc' => __('Buttons, Preise, Akzente.', 'checkando'), 'default' => '#4F46E5', 'css' => 'width:6em;'],
                    ['type' => 'color', 'id' => 'easycheckout_design[bg]', 'title' => __('Hintergrund', 'checkando'), 'default' => '#F9FAFB', 'css' => 'width:6em;'],
                    ['type' => 'color', 'id' => 'easycheckout_design[text]', 'title' => __('Textfarbe', 'checkando'), 'default' => '#111827', 'css' => 'width:6em;'],
                    ['type' => 'color', 'id' => 'easycheckout_design[buttonText]', 'title' => __('Button-Textfarbe', 'checkando'), 'default' => '#FFFFFF', 'css' => 'width:6em;'],
                    ['type' => 'number', 'id' => 'easycheckout_design[radius]', 'title' => __('Ecken-Radius (px)', 'checkando'),
                     'default' => '8', 'custom_attributes' => ['min' => 0, 'max' => 32], 'css' => 'width:6em;'],
                    ['type' => 'select', 'id' => 'easycheckout_design[font]', 'title' => __('Schrift', 'checkando'),
                     'default' => 'site', 'options' => [
                        'site'   => __('Website font (recommended)', 'checkando'),
                        'system' => __('Neutrale System-Schrift', 'checkando'),
                     ]],
                    ['type' => 'checkbox', 'id' => 'easycheckout_design[showPowered]', 'title' => __('„Powered by"-Hinweis', 'checkando'),
                     'label' => __('Show “Powered by easyCheckout” at the bottom of the checkout', 'checkando'),
                     'default' => 'no',
                     'desc' => __('Off by default. When enabled, a small link to easycheckout.ch appears at the end of the checkout.', 'checkando')],
                    ['type' => 'sectionend', 'id' => 'ec_design_e'],
                ];
            case 'shop':
                return [
                    ['type' => 'title', 'id' => 'ec_shop_t', 'title' => __('Shop & Firma', 'checkando'),
                     'desc' => __('Appears as the issuer on order confirmations, Swiss QR bills and as the email sender.', 'checkando')],
                    ['type' => 'text', 'id' => 'easycheckout_company[name]', 'title' => __('Firmenname', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[street]', 'title' => __('Strasse & Nr.', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[postalCode]', 'title' => __('PLZ', 'checkando'), 'css' => 'width:8em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[city]', 'title' => __('Ort', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[country]', 'title' => __('Land', 'checkando'), 'default' => 'CH', 'css' => 'width:8em;'],
                    ['type' => 'email', 'id' => 'easycheckout_company[email]', 'title' => __('E-Mail', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[phone]', 'title' => __('Telefon', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_company[vatNumber]', 'title' => __('MwSt-Nummer', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'sectionend', 'id' => 'ec_shop_e'],
                ];
            case 'invoice':
                return [
                    ['type' => 'title', 'id' => 'ec_inv_t', 'title' => __('Rechnung & Bankverbindung', 'checkando'),
                     'desc' => __('Basis for bank transfers and Swiss QR bills for local orders.', 'checkando')],
                    ['type' => 'text', 'id' => 'easycheckout_bank[iban]', 'title' => __('IBAN / QR-IBAN', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_bank[holder]', 'title' => __('Kontoinhaber', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'text', 'id' => 'easycheckout_bank[bankName]', 'title' => __('Bank', 'checkando'), 'css' => 'width:24em;'],
                    ['type' => 'number', 'id' => 'easycheckout_invoice[due_days]', 'title' => __('Zahlungsfrist (Tage)', 'checkando'),
                     'default' => '30', 'custom_attributes' => ['min' => 0, 'max' => 120], 'css' => 'width:6em;',
                     'desc' => __('0 = do not show a payment deadline.', 'checkando')],
                    ['type' => 'textarea', 'id' => 'easycheckout_invoice[footer]', 'title' => __('Footer text', 'checkando'),
                     'css' => 'width:24em;height:5em;',
                     'desc' => __('Appears at the end of the order confirmation and email (e.g. thank-you note, legal notices).', 'checkando')],
                    ['type' => 'sectionend', 'id' => 'ec_inv_e'],
                ];
            case 'emails':
                return [
                    ['type' => 'title', 'id' => 'ec_mail_t', 'title' => __('Order confirmation (email)', 'checkando'),
                     'desc' => __('Template for the order confirmation for local orders (bank transfer/QR). Empty fields use the default template. Placeholders: {ref}, {name}, {firma}, {positionen}, {total}, {waehrung}, {iban}, {empfaenger}, {bank}, {zahlungsfrist}, {rechnungsadresse}, {lieferadresse}, {art}, {fusszeile}. Note: emails of the WooCommerce order flow are managed under WooCommerce → Settings → Emails.', 'checkando')],
                    ['type' => 'text', 'id' => 'easycheckout_emails[from_name]', 'title' => __('Absender-Name', 'checkando'),
                     'css' => 'width:24em;', 'desc' => __('Leer = Firmenname aus Shop & Firma.', 'checkando')],
                    ['type' => 'email', 'id' => 'easycheckout_emails[from_email]', 'title' => __('Absender-Adresse', 'checkando'),
                     'css' => 'width:24em;', 'desc' => __('Leer = E-Mail aus Shop & Firma.', 'checkando')],
                    ['type' => 'text', 'id' => 'easycheckout_emails[subject]', 'title' => __('Betreff', 'checkando'),
                     'css' => 'width:24em;', 'placeholder' => __('Order confirmation {ref}', 'checkando')],
                    ['type' => 'textarea', 'id' => 'easycheckout_emails[body]', 'title' => __('Inhalt', 'checkando'),
                     'css' => 'width:40em;height:16em;', 'placeholder' => __('Leer = Standard-Vorlage', 'checkando')],
                    ['type' => 'checkbox', 'id' => 'easycheckout_emails[bcc_shop]', 'title' => __('Kopie an Shop', 'checkando'),
                     'desc' => __('Send a blind copy of every order confirmation to the shop email address.', 'checkando'), 'default' => 'no'],
                    ['type' => 'sectionend', 'id' => 'ec_mail_e'],
                ];
        }
        return [];
    }

    public function output() {
        global $current_section;
        // WICHTIG: Sektions-Navigation (Zahlung & Kasse | Design | …) selbst
        // rendern. WooCommerce zeichnet die Links nur automatisch für seine
        // eigenen WC_Settings_Page-Klassen — für unseren filter-basierten Tab
        // erschienen die Unter-Sektionen sonst NIE (Logo-Feld unerreichbar).
        $this->output_section_nav();

        if ($current_section === '' || $current_section === null) {
            $gateways = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : [];
            if (isset($gateways['easycheckout'])) {
                $gateways['easycheckout']->admin_options();
            }
            return;
        }
        // Rechnung-Sektion: Bankdaten aus dem verbundenen Konto (Onboarding)
        // einmalig vorbefüllen, bevor die Felder gerendert werden.
        if ($current_section === 'invoice') {
            $this->prefill_bank_from_account();
        }
        woocommerce_admin_fields($this->fields($current_section));
        if ($current_section === 'emails') {
            $this->output_platform_templates();
        }
        if ($current_section === 'invoice') {
            $this->output_bank_hint();
        }
    }

    /** Bankdaten des verbundenen Kontos (gecacht pro Request). */
    private function account_bank_info() {
        static $cache = null;
        if ($cache !== null) { return $cache; }
        $api = new Native_API();
        $res = $api->request('GET', '/api/auth/bank-info', null, ['keep_session_on_401' => true]);
        $cache = (!is_wp_error($res) && is_array($res['body'] ?? null)) ? $res['body'] : [];
        return $cache;
    }

    /**
     * Bankverbindung aus dem Konto übernehmen, WENN die lokale Option noch leer
     * ist (einmalig). So erscheint die im Onboarding hinterlegte IBAN/Inhaber/Bank
     * automatisch in der Rechnung-Sektion.
     */
    private function prefill_bank_from_account() {
        $bank = (array) get_option('easycheckout_bank', []);
        $isEmpty = empty($bank['iban']) && empty($bank['holder']) && empty($bank['bankName']);
        if (!$isEmpty) { return; }
        $info = $this->account_bank_info();
        if (empty($info)) { return; }
        $new = array_merge($bank, [
            'iban'     => isset($info['iban']) ? sanitize_text_field($info['iban']) : '',
            'holder'   => isset($info['holder']) ? sanitize_text_field($info['holder']) : '',
            'bankName' => isset($info['bankName']) ? sanitize_text_field($info['bankName']) : '',
        ]);
        if ($new['iban'] || $new['holder'] || $new['bankName']) {
            update_option('easycheckout_bank', $new, false);
        }
    }

    /** Hinweis mit den letzten IBAN-Stellen aus dem Stripe-Onboarding (falls IBAN noch fehlt). */
    private function output_bank_hint() {
        $info = $this->account_bank_info();
        $bank = (array) get_option('easycheckout_bank', []);
        if (empty($info) || empty($info['ibanLast4']) || !empty($bank['iban'])) { return; }
        echo '<p class="description" style="margin-top:4px;">'
            . sprintf(
                /* translators: 1: Bankname, 2: letzte 4 Stellen der IBAN */
                esc_html__('Bank stored in the easyCheckout onboarding: %1$s (IBAN ending in %2$s). For security reasons the payment processor only shares the last digits — please enter the full IBAN above so that it appears on QR bills.', 'checkando'),
                '<strong>' . esc_html($info['bankName']) . '</strong>',
                '<strong>••••' . esc_html($info['ibanLast4']) . '</strong>'
            )
            . '</p>';
    }

    /** Sektions-Navigation als WooCommerce-typische „subsubsub"-Linkleiste. */
    private function output_section_nav() {
        global $current_section;
        $sections = $this->sections([]);
        if (empty($sections) || count($sections) < 2) {
            return;
        }
        $cur  = ($current_section === null) ? '' : $current_section;
        $keys = array_keys($sections);
        $last = end($keys);
        echo '<ul class="subsubsub">';
        foreach ($sections as $id => $label) {
            $url = admin_url('admin.php?page=wc-settings&tab=' . self::TAB . ($id ? '&section=' . sanitize_title($id) : ''));
            echo '<li><a href="' . esc_url($url) . '" class="' . ($cur === $id ? 'current' : '') . '">'
                . esc_html($label) . '</a>' . ($id === $last ? '' : ' | ') . '</li>';
        }
        echo '</ul><br class="clear" />';
    }

    /**
     * Plattform-Mail-Vorlagen (Online-Zahlungen über das easyCheckout-Konto):
     * Bestellbestätigung an den Käufer + „Neue Bestellung" an den Händler.
     * Werden per JWT-API im Konto gespeichert (gleiche Vorlagen wie im
     * easyCheckout-Dashboard unter „E-Mails").
     */
    /** Hat der verbundene Tarif die Rechnungs-Funktion? (gecacht) */
    private function plan_has_invoices() {
        static $cache = null;
        if ($cache !== null) { return $cache; }
        $api = new Native_API();
        $res = $api->request('GET', '/api/auth/me', null, ['keep_session_on_401' => true]);
        $cache = false;
        if (!is_wp_error($res) && is_array($res['body'] ?? null)) {
            $m = $res['body']['merchant'] ?? $res['body'];
            $cache = !empty($m['planLimits']['invoices']);
        }
        return $cache;
    }

    /**
     * Vorlagen-Typen. Gelten für ALLE Bestellungen (WooCommerce wie Standalone),
     * da beide dieselben Plattform-Mail-Funktionen durchlaufen.
     * Rechnung + Mahnung erscheinen NUR, wenn der Tarif Rechnungen enthält.
     */
    private function platform_types() {
        $types = [
            'confirmation'   => ['label' => __('Order confirmation to buyer', 'checkando'),
                'vars' => '{{customer_name}}, {{order_number}}, {{items}}, {{total}}, {{subtotal}}, {{vat_amount}}, {{company_name}}, {{company_address}}, {{company_email}}, {{date}}'],
            'merchant_order' => ['label' => __('„Neue Bestellung" an dich', 'checkando'),
                'vars' => '{{customer_name}}, {{customer_email}}, {{order_number}}, {{items}}, {{total}}, {{company_name}}, {{date}}'],
            'decline'        => ['label' => __('Payment failed (to buyer)', 'checkando'),
                'vars' => '{{customer_name}}, {{order_number}}, {{total}}, {{company_name}}'],
            'refund'         => ['label' => __('Refund confirmed (to buyer)', 'checkando'),
                'vars' => '{{customer_name}}, {{order_number}}, {{total}}, {{company_name}}'],
        ];
        if ($this->plan_has_invoices()) {
            $types['invoice']  = ['label' => __('Invoice to buyer', 'checkando'),
                'vars' => '{{customer_name}}, {{invoice_number}}, {{invoice_date}}, {{due_date}}, {{total}}, {{invoice_url}}, {{company_name}}, {{company_email}}'];
            $types['reminder'] = ['label' => __('Mahnung / Zahlungserinnerung', 'checkando'),
                'vars' => '{{customer_name}}, {{invoice_number}}, {{due_date}}, {{total}}, {{invoice_url}}, {{company_name}}'];
        }
        return $types;
    }

    private function output_platform_templates() {
        $api = new Native_API();
        echo '<h2>' . esc_html__('Online-Zahlungs-Mails (easyCheckout-Konto)', 'checkando') . '</h2>';

        $res = $api->request('GET', '/api/emails', null, ['keep_session_on_401' => true]);
        if (is_wp_error($res)) {
            echo '<p class="description">'
                . esc_html__('The easyCheckout platform sends these emails for card/TWINT payments. To edit them, the plugin must be connected to your easyCheckout account (menu “EasyCheckout” → Sign in).', 'checkando')
                . '</p>';
            return;
        }
        $templates = [];
        foreach ((array) ($res['body']['templates'] ?? []) as $t) {
            if (!empty($t['type'])) { $templates[$t['type']] = $t; }
        }

        echo '<p class="description">'
            . esc_html__('These templates apply to ALL orders — WooCommerce and standalone. Empty = default template.', 'checkando')
            . ' <strong>' . esc_html__('HTML oder reiner Text:', 'checkando') . '</strong> '
            . esc_html__('If you write HTML, it is sent as HTML; plain text is sent as text with your line breaks — both work.', 'checkando')
            . ' ' . esc_html__('The sender is easycheckout.ch; you can verify your own sender domain in the easyCheckout dashboard.', 'checkando')
            . '</p>';
        if (!$this->plan_has_invoices()) {
            echo '<p class="description">' . esc_html__('Note: The templates for invoices and reminders appear here as soon as your plan includes invoices (from “Rechnungen” / “Basic” / “Pro”).', 'checkando') . '</p>';
        }
        // Versand-Schalter: welche Plattform-Mails überhaupt rausgehen.
        $flags = ['sendOrderConfirmationEmail' => true, 'sendOrderInvoiceEmail' => true];
        $fres = $api->request('GET', '/api/emails/settings', null, ['keep_session_on_401' => true]);
        if (!is_wp_error($fres) && is_array($fres['body'] ?? null)) {
            foreach (array_keys($flags) as $k) {
                if (isset($fres['body'][$k])) { $flags[$k] = (bool) $fres['body'][$k]; }
            }
        }
        echo '<table class="form-table">';
        echo '<tr valign="top"><th scope="row" class="titledesc">' . esc_html__('Versand', 'checkando') . '</th><td class="forminp">';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="ec_platform_flags[sendOrderConfirmationEmail]" value="1" ' . checked($flags['sendOrderConfirmationEmail'], true, false) . ' /> '
            . esc_html__('Send the easyCheckout order confirmation to the buyer', 'checkando') . '</label>';
        echo '<label style="display:block;"><input type="checkbox" name="ec_platform_flags[sendOrderInvoiceEmail]" value="1" ' . checked($flags['sendOrderInvoiceEmail'], true, false) . ' /> '
            . esc_html__('Send the invoice (with PDF attachment) to the buyer', 'checkando') . '</label>';
        echo '<p class="description">' . esc_html__('Turn this off if WooCommerce should handle the customer emails (avoids duplicate emails). The “New order” email to you is not affected.', 'checkando') . '</p>';
        echo '<input type="hidden" name="ec_platform_flags[_present]" value="1" />';
        echo '</td></tr>';
        foreach ($this->platform_types() as $type => $def) {
            $t = $templates[$type] ?? null;
            $subject = $t['subject'] ?? '';
            $body = $t['body'] ?? '';
            echo '<tr valign="top"><th scope="row" class="titledesc">' . esc_html($def['label']) . '</th><td class="forminp">';
            echo '<input type="text" name="ec_platform_mail[' . esc_attr($type) . '][subject]" style="width:40em;margin-bottom:6px;" placeholder="' . esc_attr__('Betreff (leer = Standard)', 'checkando') . '" value="' . esc_attr($subject) . '" /><br/>';
            echo '<textarea name="ec_platform_mail[' . esc_attr($type) . '][body]" style="width:40em;height:10em;" placeholder="' . esc_attr__('Inhalt – HTML oder reiner Text (leer = Standard)', 'checkando') . '">' . esc_textarea($body) . '</textarea>';
            echo '<p class="description">' . esc_html__('Platzhalter:', 'checkando') . ' <code>' . esc_html($def['vars']) . '</code></p>';
            echo '</td></tr>';
        }
        echo '</table>';
    }

    /** Plattform-Vorlagen speichern (Upsert via JWT-API; leer = löschen). */
    private function save_platform_templates() {
        if (!isset($_POST['ec_platform_mail']) || !is_array($_POST['ec_platform_mail'])) {
            return;
        }
        $api = new Native_API();

        // Versand-Schalter (nur wenn der Block gerendert war, erkennbar am
        // _present-Marker — sonst würden fehlende Checkboxen als "aus" gedeutet).
        if (isset($_POST['ec_platform_flags']['_present'])) {
            $api->request('PATCH', '/api/emails/settings', [
                'sendOrderConfirmationEmail' => !empty($_POST['ec_platform_flags']['sendOrderConfirmationEmail']),
                'sendOrderInvoiceEmail'      => !empty($_POST['ec_platform_flags']['sendOrderInvoiceEmail']),
            ], ['keep_session_on_401' => true]);
        }
        $existing = [];
        $res = $api->request('GET', '/api/emails', null, ['keep_session_on_401' => true]);
        if (!is_wp_error($res)) {
            foreach ((array) ($res['body']['templates'] ?? []) as $t) {
                if (!empty($t['type'])) { $existing[$t['type']] = $t; }
            }
        }
        foreach ($this->platform_types() as $type => $def) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC prüft den Nonce vor woocommerce_update_options_*.
            $in = isset($_POST['ec_platform_mail'][$type]) && is_array($_POST['ec_platform_mail'][$type])
                ? wp_unslash($_POST['ec_platform_mail'][$type]) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Felder werden unten einzeln bereinigt.
                : [];
            $subject = trim(sanitize_text_field((string) ($in['subject'] ?? '')));
            // Vorlagen dürfen HTML enthalten (Mail-Inhalt), aber nur erlaubtes.
            $body = trim(wp_kses_post((string) ($in['body'] ?? '')));
            if ($subject !== '' && $body !== '') {
                $api->request('POST', '/api/emails', [
                    'type' => $type, 'subject' => $subject, 'body' => $body, 'isActive' => true,
                ], ['keep_session_on_401' => true]);
            } elseif ($subject === '' && $body === '' && isset($existing[$type]['id'])) {
                // Beide Felder geleert -> zurück zur Standard-Vorlage.
                $api->request('DELETE', '/api/emails/' . (int) $existing[$type]['id'], null, ['keep_session_on_401' => true]);
            }
        }
    }

    public function save() {
        global $current_section;
        if ($current_section === '' || $current_section === null) {
            $gateways = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : [];
            if (isset($gateways['easycheckout'])) {
                $gateways['easycheckout']->process_admin_options();
            }
            return;
        }
        woocommerce_update_options($this->fields($current_section));

        if ($current_section === 'emails') {
            $this->save_platform_templates();
        }

        if ($current_section === 'design') {
            $design = (array) get_option('easycheckout_design', []);

            // WICHTIG: Den eigenen Feldtyp „easycheckout_media" (Logo) speichert
            // woocommerce_update_options NICHT automatisch -> hier explizit aus
            // $_POST übernehmen. Sonst bleibt das Logo trotz Auswahl leer.
            // phpcs:ignore WordPress.Security.NonceVerification -- WC prüft den Nonce vor woocommerce_update_options_*.
            if (isset($_POST['easycheckout_design']['logoUrl'])) {
                $design['logoUrl'] = esc_url_raw(trim(sanitize_text_field(wp_unslash($_POST['easycheckout_design']['logoUrl']))));
                update_option('easycheckout_design', $design);
            }

            // Primärfarbe in die Gateway-Einstellung spiegeln, damit native Kasse
            // (--ec-p via Design::color) und Design-Sektion nie auseinanderlaufen.
            if (!empty($design['primary'])) {
                $s = (array) get_option('woocommerce_easycheckout_settings', []);
                $s['brand_color'] = $design['primary'];
                update_option('woocommerce_easycheckout_settings', $s);
            }
        }
    }

    /** Mediathek nur auf unserem Tab laden. */
    public function maybe_enqueue_media($hook) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur die Wahl des Reiters, keine Aktion.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        if ($hook === 'woocommerce_page_wc-settings' && $tab === self::TAB) {
            wp_enqueue_media();
            wp_enqueue_script('easycheckout-media-pick', EASYCHECKOUT_PLUGIN_URL . 'assets/js/media-pick.js', ['jquery'], EASYCHECKOUT_VERSION, true);
            wp_localize_script('easycheckout-media-pick', 'easycheckoutMediaPick', [
                'title' => __('Choose logo', 'checkando'),
            ]);
        }
    }

    /** Feldtyp: Bild-URL + „Bild wählen"-Button (WP-Mediathek). */
    public function field_media($field) {
        $option_value = \WC_Admin_Settings::get_option($field['id'], '');
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr($field['id']); ?>"><?php echo esc_html($field['title']); ?></label>
            </th>
            <td class="forminp">
                <input name="<?php echo esc_attr($field['id']); ?>" id="<?php echo esc_attr($field['id']); ?>"
                       type="url" style="width:24em;" value="<?php echo esc_attr($option_value); ?>"
                       placeholder="https://…/logo.png" />
                <button type="button" class="button ec-media-pick" data-target="<?php echo esc_attr($field['id']); ?>">
                    <?php esc_html_e('Choose image', 'checkando'); ?>
                </button>
                <?php if (!empty($field['desc'])) : ?><p class="description"><?php echo esc_html($field['desc']); ?></p><?php endif; ?>
                <?php if ($option_value) : ?>
                    <p><img src="<?php echo esc_url($option_value); ?>" style="max-height:60px;max-width:220px;border:1px solid #e5e7eb;border-radius:6px;padding:4px;background:#fff;" alt="" /></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }
}
