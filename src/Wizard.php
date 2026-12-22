<?php

/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

namespace GlpiPlugin\Metademands;

use GlpiPlugin\Metademands\Fields\Date;
use CommonDBTM;
use CommonGLPI;
use CommonITILActor;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use Glpi\RichText\RichText;
use GlpiPlugin\Metademands\Fields\Forminformation;
use GlpiPlugin\Servicecatalog\Category;
use GlpiPlugin\Servicecatalog\Config as ServiceCatalogConfig;
use Html;
use ITILCategory;
use KnowbaseItem;
use Plugin;
use Session;
use Toolbox;
use User;

/**
 * Class Wizard
 */
class Wizard extends CommonDBTM
{
    public static string $rightname = 'plugin_metademands';

    /**
     * The class reads the table of another class (getTable()): no generic creation, update or
     * deletion through it (REST API, generic form route), which skipped the checks and the
     * validations of that class
     */
    public function canCreateItem(): bool
    {
        return false;
    }

    public function canUpdateItem(): bool
    {
        return false;
    }

    public function canDeleteItem(): bool
    {
        return false;
    }

    public function canPurgeItem(): bool
    {
        return false;
    }

    /**
     * __contruct function where initialize some variables
     *
     * @global array $CFG_GLPI
     */
    public function __construct()
    {
        //        $this->table = "glpi_plugin_metademands_metademands";
    }

    /**
     * Return the table used to store this object
     *
     * @param string $classname Force class (to avoid late_binding on inheritance)
     *
     * @return string
     **/
    public static function getTable($classname = null)
    {
        return CommonDBTM::getTable(Metademand::class);
    }

    /**
     * Normalize richtext textarea upload POST data into standard upload arrays.
     *
     * When Html::file() is called with name="field[N]" (from Textarea::textarea()),
     * jQuery File Upload creates inputs named _field[N][idx], _prefix_field[N][idx],
     * _tag_field[N][idx] instead of the standard _filename[idx] etc.
     * This method converts those field-specific names to the standard format so
     * adddraft.php and addform.php can store them uniformly in the session.
     *
     * @param array $post $_POST data
     * @return array{_filename: list<string>, _prefix_filename: list<string>, _tag_filename: list<string>}
     */
    public static function extractRichtextFieldUploads(array $post): array
    {
        $result = [
            '_filename'        => [],
            '_prefix_filename' => [],
            '_tag_filename'    => [],
        ];

        if (!isset($post['_field']) || !is_array($post['_field'])) {
            return $result;
        }

        foreach ($post['_field'] as $field_id => $files) {
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $idx => $filename) {
                if (empty($filename)) {
                    continue;
                }
                $result['_filename'][]        = $filename;
                $result['_prefix_filename'][] = $post['_prefix_field'][$field_id][$idx] ?? '';
                $result['_tag_filename'][]    = $post['_tag_field'][$field_id][$idx] ?? '';
            }
        }

        return $result;
    }

    public static function getIcon()
    {
        return "ti ti-device-imac-search";
    }

    /**
     * functions mandatory
     * getTypeName(), canCreate(), canView()
     *
     * @param int $nb
     *
     * @return string
     */
    public static function getTypeName($nb = 0)
    {
        return __('Wizard overview', 'metademands');
    }

    /**
     * @return bool|int
     */
    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    /**
     * @return bool
     */
    public static function canCreate(): bool
    {
        if (Session::haveRightsOr(self::$rightname, [CREATE, UPDATE, DELETE])
            || Session::haveRight(Profile::RIGHT_CREATEMETA, READ)) {
            return true;
        }
        return false;
    }

    /**
     *
     * @param CommonGLPI $item
     * @param int $withtemplate
     *
     * @return string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item->getType() == Metademand::class) {
            if ($_SESSION['glpishow_count_on_tabs']) {
                $dbu = new DbUtils();
                return self::createTabEntry(
                    self::getTypeName(),
                    $dbu->countElementsInTable(
                        $this->getTable(),
                        ["id" => $item->getID()],
                    ),
                );
            }
            return self::getTypeName();
        }
        return '';
    }

    /**
     *
     * @static
     *
     * @param CommonGLPI $item
     * @param int $tabnum
     * @param int $withtemplate
     *
     * @return bool|true
     * @throws \GlpitestSQLError
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $field = new self();

        if ($item->getType() == Metademand::class) {
            $field->showForm(0, ["item" => $item]);
        }
        return true;
    }

    /**
     * @param       $ID
     * @param array $options
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public function showForm($ID, $options = [])
    {
        if (!$this->canview()) {
            return false;
        }
        if (!$this->cancreate()) {
            return false;
        }
        Html::requireJs('tinymce');

        $metademand = new Metademand();

        if ($ID > 0) {
            $this->check($ID, READ);
            $metademand->getFromDB($this->fields['plugin_metademands_metademands_id']);
        } else {
            //Create item
            $item = $options['item'];
            $canedit = $metademand->can($item->fields['id'], UPDATE);
            $this->getEmpty();
            $this->fields["plugin_metademands_metademands_id"] = $item->fields['id'];
            $this->fields['color'] = '#000';
        }

        $wizard = new Wizard();
        $options = [
            'step' => Metademand::STEP_SHOW,
            'metademands_id' => $item->getID(),
            'preview' => true,
        ];

        // showWizard() still prints its markup; the legacy $background_color read here was
        // dead code, nothing downstream ever used it.
        ob_start();
        $wizard->showWizard($options);
        $wizard_html = (string) ob_get_clean();

        TemplateRenderer::getInstance()->display('@metademands/wizard/preview.html.twig', [
            'title'       => Wizard::getTypeName(),
            'wizard_html' => $wizard_html,
        ]);

        return true;
    }

    /**
     * @param User $user
     */
    public static function showUserInformations(User $user)
    {
        echo $user->getInfoCard();

        $cond['is_requester'] = 1;
        $groups = Field::getUserGroup(
            $_SESSION['glpiactiveentities'],
            $user->getID(),
            $cond,
            false,
        );
        $style = '';
        if (!empty($user->fields['picture'])) {
            $style = 'tooltip_group_text';
        }
    }

    /**
     * @param $parameters
     * @return void
     */
    public static function showMetademandTitle($meta, $parameters)
    {
        TemplateRenderer::getInstance()->display(
            '@metademands/wizard/metademand_title.html.twig',
            self::getMetademandTitleContext($meta, $parameters),
        );
    }

    /**
     * Context of wizard/metademand_title.html.twig.
     *
     * @param Metademand $meta
     * @param array      $parameters
     *
     * @return array<string, mixed>
     */
    private static function getMetademandTitleContext($meta, $parameters): array
    {
        $config = Config::getInstance();

        $title_color       = "#000";
        $background_color  = "#000";
        $style_title_color = "";
        if (!empty($own_title_color = Metademand::getTitleColor($meta->fields))) {
            $title_color       = $own_title_color;
            // Lifted off a dark background in the dark theme, as the titles of the blocks
            $style_title_color = Metademand::toThemedForeground($title_color) ?: $title_color;
        }
        if (!empty($meta->fields['background_color'])) {
            $background_color = $meta->fields['background_color'];
        }
        $background_color = Metademand::toThemedBackground($background_color);
        $icon_color = "color:color-mix(in srgb, transparent, "
            . (Metademand::toThemedForeground(Metademand::getIconColor($meta->fields) ?: $title_color) ?: $title_color)
            . " var(--tblr-link-opacity, 100%))";

        // Its own icon, unless a Font Awesome one: then the one configured for its type
        $icon = Metademand::getDisplayIcon($meta->fields, '');

        // Name of the illustration, drawn by render_illustration() in the template.
        $illustration = (string) ($meta->fields['illustration'] ?? '');

        if (empty($title = Metademand::displayField($meta->getID(), 'name'))) {
            $title = $meta->getName();
        }

        $category_completename = "";
        if (isset($parameters['itilcategories_id'])
            && isset($_SESSION['servicecatalog']['sc_itilcategories_id'])) {
            $cats = json_decode($_SESSION['servicecatalog']['sc_itilcategories_id'], true);
            if (is_array($cats) && count($cats) > 1) {
                $itil_category = new ITILCategory();
                if ($itil_category->getFromDB($parameters['itilcategories_id'])) {
                    $category_completename = $itil_category->fields['completename'];
                }
            }
        }

        $category_details_id  = 0;
        $category_details_url = "";
        if (Plugin::isPluginActive('servicecatalog')) {
            $configsc = new ServiceCatalogConfig();
            $seedetail = 1;
            // Kept as a string literal on purpose: servicecatalog is an optional plugin and the
            // class may simply not exist here.
            if (method_exists("GlpiPlugin\\Servicecatalog\\Config", "getDetailBeforeFormRedirect")) {
                $seedetail = $configsc->getDetailBeforeFormRedirect();
            }
            if ($configsc->seeCategoryDetails() && $seedetail == 0) {
                $itilcategories_id = 0;
                $cats = json_decode($_SESSION['servicecatalog']['sc_itilcategories_id'] ?? '', true);
                if (is_array($cats) && count($cats) == 1) {
                    foreach ($cats as $cat) {
                        $itilcategories_id = $cat;
                    }
                }
                $helpdesk_category = new Category();
                if ($itilcategories_id > 0 && $helpdesk_category->getFromDBByCategory($itilcategories_id)
                    && ($helpdesk_category->fields['comment_incident'] != null
                        || $helpdesk_category->fields['comment_request'] != null
                        || $helpdesk_category->fields['service_detail'] != null
                        || $helpdesk_category->fields['service_users'] != null
                        || $helpdesk_category->fields['service_ttr'] != null
                        || $helpdesk_category->fields['service_use'] != null
                        || $helpdesk_category->fields['service_supervision'] != null
                        || $helpdesk_category->fields['service_rules'] != null)) {
                    $category_details_id  = $itilcategories_id;
                    $category_details_url = PLUGIN_SERVICECATALOG_WEBDIR . "/front/categorydetail.form.php?type="
                        . $meta->fields['type'] . "&category_id=" . $itilcategories_id;
                }
            }
        }

        $settings_url = "";
        if (Session::getCurrentInterface() == 'central'
            && Session::haveRight(Metademand::$rightname, UPDATE)
            // Not given by every caller (Draft::showDraft()): the form is then not consulted
            && empty($parameters['seeform'])) {
            $settings_url = Toolbox::getItemTypeFormURL(Metademand::class) . "?id=" . $meta->getID();
        }

        // Rich HTML authored in TinyMCE by the metademand designer, sanitized by |safe_html.
        $comment = "";
        if (!empty($meta->fields['comment'])) {
            if (empty($comment = Metademand::displayField($meta->getID(), 'comment'))) {
                $comment = $meta->fields['comment'];
            }
        }

        if (!isset($parameters['from_draft'])) {
            $parameters['from_draft'] = 0;
        }
        $models_and_drafts = null;
        if ($parameters['from_draft'] == 0) {
            $models_and_drafts = self::getModelsAndDraftsContext($parameters, true);
        }

        // Who files the request and where, on the right of the title (configuration "Show
        // requester informations"): neither in the preview nor when an answer is consulted
        $requester = null;
        if (!empty($config['show_requester_informations'])
            && empty($parameters['preview'])
            && empty($parameters['seeform'])
            && ($users_id = Session::getLoginUserID()) !== false) {
            $requester = [
                'name'   => getUserName((int) $users_id),
                'entity' => \Dropdown::getDropdownName('glpi_entities', (int) ($_SESSION['glpiactive_entity'] ?? 0)),
            ];
        }

        return [
            'background_color'      => $background_color,
            'style_title_color'     => $style_title_color,
            'icon_color'            => $icon_color,
            'illustration'          => $illustration,
            'icon'                  => $icon,
            'is_fa_icon'            => str_contains($icon, 'fa-'),
            'title'                 => $title,
            'cat_name'              => $parameters['cat_name'] ?? "",
            'category_completename' => $category_completename,
            'category_details_id'   => $category_details_id,
            'category_details_url'  => $category_details_url,
            'settings_url'          => $settings_url,
            'comment'               => $comment,
            // The whole comment in the tooltip of the title, which shows its first lines only
            'comment_tooltip'       => $comment !== '' ? RichText::getTextFromHtml((string) $comment) : '',
            'models_and_drafts'     => $models_and_drafts,
            'requester'             => $requester,
        ];
    }

    /**
     * Context of wizard/models_and_drafts.html.twig: the drop-down holding the models, the
     * created forms and the drafts of the current user for a metademand.
     *
     * @param array $parameters
     * @param bool  $with_title whether the metademand title is shown above the toggle
     *
     * @return array<string, mixed>|null null when the drop-down is not displayed
     */
    private static function getModelsAndDraftsContext(array $parameters, bool $with_title): ?array
    {
        if (!empty($parameters['preview']) || !empty($parameters['seeform'])) {
            return null;
        }

        $config = Config::getInstance();
        $user_id = Session::getLoginUserID();
        $meta_id = $parameters['metademands_id'];

        $tabs = [
            [
                'id' => 'divformmodels',
                'label' => __('Your models', 'metademands'),
                'lists' => [
                    Form::getPrivateFormsContext($user_id, $meta_id),
                    Form::getPublicFormsContext($meta_id),
                ],
            ],
            [
                'id' => 'divforms',
                'label' => __('Your created forms', 'metademands'),
                'lists' => [Form::getUserFormsContext($user_id, $meta_id)],
            ],
        ];

        if ($config['use_draft']) {
            $tabs[] = [
                'id' => 'divdrafts',
                'label' => __('Your drafts', 'metademands'),
                'lists' => [Draft::getUserDraftsContext($user_id, $meta_id)],
            ];
        }

        return [
            'toggle_class' => $with_title ? 'mydraft-withtitle' : 'mydraft-withouttitle',
            'toggle_title' => _x('button', 'Your forms', 'metademands'),
            'tabs' => $tabs,
        ];
    }

    /**
     * @param $options
     *
     * @return bool
     * @throws \GlpitestSQLError
     */
    public function showWizard($options)
    {
        $parameters = [
            'step' => Metademand::STEP_INIT,
            'metademands_id' => 0,
            'preview' => false,
            'seeform' => false,
            'tickets_id' => 0,
            'current_ticket_id' => 0,
            'meta_validated' => 1,
            'resources_id' => 0,
            'resources_step' => '',
            'ancestor_tickets_id' => 0,
            'meta_type' => '',
            'block_id' => 0,
            'itilcategories_id' => 0,
            'defaultvalues' => [],
            // Opened by the "Preview" button of the "Wizard creation" tab: the form as the
            // requesters fill it, even in maintenance for whoever may update the metademand
            'render' => false,
        ];

        // if given parameters, override defaults
        foreach ($parameters as $key => $value) {
            if (isset($options[$key])) {
                $parameters[$key] = $options[$key];
            }
        }
        $_SESSION['servicecatalog']['sc_itilcategories_id'] = $parameters['itilcategories_id'];
        // Retrieve session values
        if (isset($_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['resources_id'])) {
            $parameters['resources_id'] = $_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['resources_id'];
        }
        if (isset($_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['resources_step'])) {
            $parameters['resources_step'] = $_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['resources_step'];
        }
        if (isset($_SESSION['plugin_metademands'][$parameters['metademands_id']]['ancestor_tickets_id'])) {
            $parameters['ancestor_tickets_id'] = $_SESSION['plugin_metademands'][$parameters['metademands_id']]['ancestor_tickets_id'];
        }
        $meta = new Metademand();
        $maintenance_mode = 0;
        $title = 1;

        if ($meta->getFromDB($parameters['metademands_id'])) {
            $maintenance_mode = $meta->fields['maintenance_mode'];
            $_SESSION['servicecatalog']['sc_itilcategories_id'] = $meta->fields['itilcategories_id'];
            $title = $meta->fields['hide_title'] ? 0 : 1;
        }

        // The groups the form is restricted to, decided before anything of the form is built
        // (its title and comment, its public models, its drafts): checked further down only, they
        // were displayed above the refusal
        $group_denied = $parameters['step'] > Metademand::STEP_LIST
            && $parameters['preview'] == 0
            && !$meta->isNewItem()
            && !Group::isUserHaveRight($meta->getID());

        $models_and_drafts = null;
        if ($parameters['step'] > Metademand::STEP_LIST && $title == 0 && !$group_denied) {
            $models_and_drafts = self::getModelsAndDraftsContext($parameters, false);
        }

        // The designer rendering the form passes the maintenance: right and entity of the
        // metademand checked
        $designer_render = $parameters['render']
            && !$meta->isNewItem()
            && $meta->can($meta->getID(), UPDATE);

        $template_vars = [
            'form_action'       => Toolbox::getItemTypeFormURL(__CLASS__),
            'models_and_drafts' => $models_and_drafts,
            'maintenance'       => ($maintenance_mode == 1 && !$parameters['preview'] && !$designer_render),
            'preview'           => (bool) $parameters['preview'],
            'breadcrumb'        => null,
            'hidden_fields'     => [],
            'header'            => "",
            'icon'              => "",
            'is_fa_icon'        => false,
            'metademand_title'  => null,
            'requester_id'      => null,
            'abort'             => "",
            'abort_message'     => "",
            'steps'             => "",
            'back_url'          => "",
        ];

        if ($template_vars['maintenance']) {
            TemplateRenderer::getInstance()->display('@metademands/wizard/wizard.html.twig', $template_vars);
            return true;
        }

        // Breadcrumb: only the service catalog interface exposes a category path to walk back up.
        if ($parameters['step'] > Metademand::STEP_LIST
            && $meta->getFromDB($parameters['metademands_id'])
            && Plugin::isPluginActive('servicecatalog')
            && Session::getCurrentInterface() != 'central'
            && $parameters['itilcategories_id'] > 0) {
            $template_vars['breadcrumb'] = self::getWizardBreadcrumbContext($meta, (int) $parameters['itilcategories_id']);
        }

        // Case of simple ticket convertion
        $template_vars['hidden_fields'] = [
            'tickets_id'          => $parameters['tickets_id'],
            'resources_id'        => $parameters['resources_id'],
            'resources_step'      => $parameters['resources_step'],
            'block_id'            => $parameters['block_id'],
            'ancestor_tickets_id' => $parameters['ancestor_tickets_id'],
        ];

        if ($parameters['step'] == Metademand::STEP_INIT) {
            // Wizard title
            $template_vars['header'] = 'init';
            $icon = Metademand::getDisplayIcon($meta->fields);
            $template_vars['icon'] = $icon;
            $template_vars['is_fa_icon'] = str_contains($icon, 'fa-');
        } elseif ($parameters['step'] == Metademand::STEP_LIST) {
            // Wizard title
            $template_vars['header'] = 'list';
            // The icon of the listed type; a metademand loaded here keeps its own (not a
            // Font Awesome one)
            $icon = Metademand::getConfigTypeIcon($parameters['meta_type']) ?: 'ti-share';
            if (!empty($meta->fields['icon'])) {
                $icon = Metademand::getDisplayIcon(['type' => $parameters['meta_type']] + $meta->fields);
            }

            $template_vars['icon'] = $icon;
            $template_vars['is_fa_icon'] = str_contains($icon, 'fa-');
            // Back to the choice of the type, which only shows with several types (a single
            // one redirects here, see getAutoRedirectUrl())
            if (count(self::countMetademandTypes()) > 1) {
                $template_vars['back_url'] = PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?step=" . Metademand::STEP_INIT;
            }
        } elseif ($parameters['step'] > Metademand::STEP_LIST) {
            $template_vars['header'] = 'form';
            if ($title == 1 && !$group_denied) {
                $template_vars['metademand_title'] = self::getMetademandTitleContext($meta, $parameters);
            }

            if ($parameters['preview'] == 0) {
                if (Step::checkSupervisorForUser($meta->getID()) == false) {
                    $template_vars['abort'] = 'silent';
                    TemplateRenderer::getInstance()->display('@metademands/wizard/wizard.html.twig', $template_vars);
                    return false;
                }
            }

            // Display user informations
            $userid = Session::getLoginUserID();
            // If ticket exists we get its first requester. tickets_id comes from $_GET and is
            // replayed from the session by several ajax endpoints, so the ticket is resolved
            // here rather than at the entry point: Ticket::getUsedActors() reads the actor
            // tables without any right or entity restriction of its own, so an arbitrary
            // identifier used to disclose the requester of any ticket and to pre-fill the
            // wizard with him. An unreadable ticket simply leaves the submitter in place.
            if (Metademand::canReadTicket($parameters['tickets_id'])) {
                $users_id_requester = Ticket::getUsedActors(
                    (int) $parameters['tickets_id'],
                    CommonITILActor::REQUESTER,
                    'users_id',
                );
                if (count($users_id_requester)) {
                    $userid = $users_id_requester[0];
                }
            }

            // Retrieve session values
            if (isset($_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['_users_id_requester'])) {
                $userid = $_SESSION['plugin_metademands'][$parameters['metademands_id']]['fields']['_users_id_requester'];
            }

            $canuse = Group::isUserHaveRight($parameters['metademands_id']);
            if ($parameters['preview'] == 1) {
                $canuse = 1;
            }
            // Rights management
            $denied_message = "";
            if (Session::getCurrentInterface() == 'central'
                && !empty($parameters['tickets_id'])
                && !Session::haveRight(\Ticket::$rightname, UPDATE)) {
                $denied_message = __("You don't have the right to update tickets", 'metademands');
            } elseif (!$canuse) {
                $denied_message = __("You don't have the right to create meta-demand", 'metademands');
            }
            if ($denied_message !== "") {
                $template_vars['abort'] = 'message';
                $template_vars['abort_message'] = $denied_message;
                TemplateRenderer::getInstance()->display('@metademands/wizard/wizard.html.twig', $template_vars);
                return false;
            }
            $template_vars['requester_id'] = $userid;
        }

        $options['resources_id'] = $parameters['resources_id'];
        $options['itilcategories_id'] = $parameters['itilcategories_id'];

        ob_start();
        self::showWizardSteps(
            $parameters['step'],
            $parameters['metademands_id'],
            $parameters['preview'],
            $options,
            $parameters['seeform'],
            $parameters['current_ticket_id'],
            $parameters['meta_validated'],
        );
        $template_vars['steps'] = (string) ob_get_clean();

        TemplateRenderer::getInstance()->display('@metademands/wizard/wizard.html.twig', $template_vars);
    }

    /**
     * Context of wizard/wizard_breadcrumb.html.twig: the service catalog breadcrumb displayed
     * above the wizard.
     *
     * @param Metademand $meta
     * @param int        $itilcategories_id
     *
     * @return array<string, mixed>
     */
    private static function getWizardBreadcrumbContext(Metademand $meta, int $itilcategories_id): array
    {
        $treename = Category::getTreeCategoryFriendlyName(
            $meta->fields['type'],
            $itilcategories_id,
            6,
        );

        $alert_style = "";
        $alert_class = "";
        $plugin = new Plugin();
        if ($plugin->getInfo('servicecatalog')["version"] > "2.0.8") {
            $config = new ServiceCatalogConfig();
            if ($config->getLayout() == ServiceCatalogConfig::BOOTSTRAPPED
                || $config->getLayout() == ServiceCatalogConfig::BOOTSTRAPPED_COLOR) {
                $alert_style = "border: 1px solid transparent;border-radius: 1px;margin: 0px;";
            }
            if ($config->getforceBackgroundColor() == 1) {
                $alert_class = "alert-important";
            }
        }

        $display_warning  = "";
        $faq_url          = "";
        $helpdesk_category = new Category();
        if ($helpdesk_category->getFromDBByCategory($itilcategories_id)) {
            if (!empty($helpdesk_category->fields['display_warning'])) {
                $display_warning = Category::displayField($helpdesk_category, 'display_warning');
            }
            if (!empty($helpdesk_category->fields['knowbaseitems_id'])
                && Session::haveRight(\KnowbaseItem::$rightname, KnowbaseItem::READFAQ)) {
                $faq_url = PLUGIN_SERVICECATALOG_WEBDIR . "/front/faq.php?from_ticket=1"
                    . "&itilcategories_id=" . $itilcategories_id
                    . "&type=" . $meta->fields['type']
                    . "&id=" . (int) $helpdesk_category->fields['knowbaseitems_id'];
            }
        }

        return [
            'tree_name'       => $treename['name'],
            // getTreeCategoryFriendlyName() json_encode()s a JavaScript string literal: decoding
            // it and dropping its quotes gives back the script source, encoded by the template.
            'tree_script'     => trim((string) json_decode($treename['script']), '"'),
            'alert_class'     => $alert_class,
            'alert_style'     => $alert_style,
            'display_warning' => $display_warning,
            'faq_url'         => $faq_url,
        ];
    }

    /**
     * @param       $step
     * @param int $metademands_id
     * @param bool $preview
     * @param array $options
     * @param bool $seeform
     * @param int $current_ticket
     * @param int $meta_validated
     * @throws \GlpitestSQLError
     */
    public static function showWizardSteps(
        $step,
        $metademands_id = 0,
        $preview = false,
        $options = [],
        $seeform = false,
        $current_ticket = 0,
        $meta_validated = 1
    ) {
        if ($preview == false) {
            // The spinner is hidden again by public/scripts/wizard_form.js: the inline
            // $(window).load() that used to do it here relied on an alias jQuery dropped in 3.0.
            TemplateRenderer::getInstance()->display('@metademands/wizard/ajax_loader.html.twig');
        }
        if ($step === Metademand::STEP_CREATE) {
            $values = $_SESSION['plugin_metademands'][$metademands_id] ?? [];
            if (count($values) > 0) {
                self::createMetademands($metademands_id, $values, $options);
            }
        } elseif ($step == 0) {
            self::listMetademandTypes();
        } else {
            switch ($step) {
                case Metademand::STEP_LIST:
                    if (isset($options['meta_type'])) {
                        $_SESSION['plugin_metademands']['type'] = $options['meta_type'];
                        self::listMetademands($options['meta_type']);
                    } else {
                        TemplateRenderer::getInstance()->display('@metademands/wizard/alert.html.twig', [
                            'message' => __('No existing forms founded', 'metademands'),
                            'level'   => 'info',
                        ]);
                    }

                    unset($_SESSION['plugin_metademands']);
                    unset($_SESSION['servicecatalog']['sc_itilcategories_id']);
                    break;

                default:
                    self::showMetademands(
                        $metademands_id,
                        $step,
                        $current_ticket,
                        $meta_validated,
                        $preview,
                        $options,
                        $seeform,
                    );
                    break;
            }
            //            Comment Fix for parameter display_type 0
            //            echo Html::hidden('step', ['value' => $step]);
        }
    }

    /**
     * @param string $limit
     *
     * @param int $type
     *
     * @return array
     * @throws \GlpitestSQLError
     */
    public static function selectMetademands($all = false, $limit = "", $type = \Ticket::DEMAND_TYPE)
    {
        global $DB;

        $criteria = [
            'SELECT' => ['id','name','comment'],
            'FROM' => 'glpi_plugin_metademands_metademands',
            'WHERE' => [
                'is_template' => 0,
                'is_deleted' => 0,
                'is_active' => 1,
                ['OR'          => [
                    'is_order'  => 1,
                    'NOT'       => ['itilcategories_id' => null],
                ],
                ],
            ],
            'ORDERBY' => 'name',
        ];
        if (!empty($limit)) {
            $criteria['LIMIT'] = $limit;
        }

        if ($type == \Ticket::INCIDENT_TYPE || $type == \Ticket::DEMAND_TYPE) {
            $criteria['WHERE'] = $criteria['WHERE'] + ['type' => $type];
            if ($all == true) {
                $criteria['WHERE'] = $criteria['WHERE'] + ['NOT'       => ['type' => null]];
            }
        } else {
            $criteria['WHERE'] = $criteria['WHERE'] + ['object_to_create' => $type];
            if ($all == true) {
                $criteria['WHERE'] = $criteria['WHERE'] + ['NOT'       => ['object_to_create' => null]];
            }
        }

        $criteria['WHERE'] = $criteria['WHERE'] + ['NOT'       => ['id' => new QuerySubQuery(
            [
                'SELECT' => 'plugin_metademands_metademands_id',
                'FROM'   => 'glpi_plugin_metademands_metademands_resources',
            ],
        )]];

        // Honor recursivity: a metademand shared from an ancestor entity (is_recursive = 1)
        // must be listed in child entities, so enable the recursive restriction (4th arg).
        $criteria['WHERE'] = $criteria['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_plugin_metademands_metademands',
            '',
            '',
            true,
        );

        $metademands = [];
        $iterator = $DB->request($criteria);

        if (count($iterator) > 0) {
            foreach ($iterator as $data) {
                $canuse = Group::isUserHaveRight($data['id']);
                $canuse_step = Step::isUserHaveRight($data['id']);
                if ($canuse && $canuse_step) {
                    if (empty($name = Metademand::displayField($data['id'], 'name'))) {
                        $name = $data['name'];
                    }
                    $metademands[$data['id']] = $name;
                }
            }
        }
        return $metademands;
    }

    public static function getMetademandTypeName($object, $type = 0)
    {
        global $PLUGIN_HOOKS;

        switch ($object) {
            case 'Ticket':
                switch ($type) {
                    case \Ticket::INCIDENT_TYPE:
                        return __('Report an incident', 'metademands');
                    case \Ticket::DEMAND_TYPE:
                        return __('Make a request', 'metademands');
                }
                break;
            case 'Problem':
                return __('Report a problem', 'metademands');
            case 'Change':
                return __('Make a change request', 'metademands');
            default:
                if (isset($PLUGIN_HOOKS['metademands'])) {
                    foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                        $new_cat = self::createPluginNewKindOfCategory($plug);
                        if (Plugin::isPluginActive($plug) && is_array($new_cat)) {
                            $objectName = $new_cat['name'];
                            return $objectName;
                        }
                    }
                }
                break;
        }
    }

    public static function countMetademandTypes()
    {
        global $PLUGIN_HOOKS;

        $data = [];

        $metademands_incidents = self::selectMetademands(false, "", \Ticket::INCIDENT_TYPE);
        if (count($metademands_incidents) > 0) {
            $data[\Ticket::INCIDENT_TYPE] = self::getMetademandTypeName('Ticket', \Ticket::INCIDENT_TYPE);
        }

        $metademands_requests = self::selectMetademands(false, "", \Ticket::DEMAND_TYPE);
        if (count($metademands_requests) > 0) {
            $data[\Ticket::DEMAND_TYPE] = self::getMetademandTypeName('Ticket', \Ticket::DEMAND_TYPE);
        }

        $metademands_problems = self::selectMetademands(false, "", "Problem");
        if (count($metademands_problems) > 0) {
            $data['Problem'] = self::getMetademandTypeName('Problem');
        }
        $metademands_changes = self::selectMetademands(false, "", "Change");
        if (count($metademands_changes) > 0) {
            $data['Change'] = self::getMetademandTypeName('Change');
        }
        if (isset($PLUGIN_HOOKS['metademands'])) {
            $pass = false;
            foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                $new_cat = self::createPluginNewKindOfCategory($plug);
                if (Plugin::isPluginActive($plug) && is_array($new_cat)) {
                    $objectCreate = $new_cat['type'];

                    $metademands_plugin = self::selectMetademands(false, "", $objectCreate);
                    if (count($metademands_plugin) > 0) {
                        $data[$objectCreate] = self::getMetademandTypeName($objectCreate);
                    }
                }
            }
        }
        return $data;
    }
    /**
     * Page the wizard skips to when a step has a single choice: the list of the only type, or
     * the form of the only meta-demand of a type.
     *
     * front/wizard.form.php redirects there before sending the page header: the header displays
     * and clears the messages of the session, so a redirection made afterwards lost the message
     * of the previous action (the success message of a creation, for instance).
     *
     * @param int|string $step      Metademand::STEP_INIT or Metademand::STEP_LIST
     * @param int|string $meta_type type listed by Metademand::STEP_LIST
     *
     * @return string|null null when the step has to be displayed
     */
    public static function getAutoRedirectUrl($step, $meta_type = 0): ?string
    {
        if ($step == Metademand::STEP_INIT) {
            $types = self::countMetademandTypes();
            if (count($types) != 1) {
                return null;
            }
            $type = array_key_first($types);
            // The list of this type may skip to its only meta-demand: go there directly
            return self::getAutoRedirectUrl(Metademand::STEP_LIST, $type)
                ?? PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?step=" . Metademand::STEP_LIST . "&meta_type=" . urlencode((string) $type);
        }

        if ($step == Metademand::STEP_LIST) {
            // Only the display by cards skips to a single meta-demand, see listMetademands()
            if (Config::getInstance()['display_type'] != 1) {
                return null;
            }
            $metademands = self::selectMetademands(false, "", $meta_type);
            if (count($metademands) != 1) {
                return null;
            }
            $meta = new Metademand();
            if ($meta->getFromDB(array_key_first($metademands))) {
                return PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?metademands_id=" . $meta->getID() . "&step=" . Metademand::STEP_SHOW;
            }
        }

        return null;
    }

    /**
     * @throws \GlpitestSQLError
     */
    public static function listMetademandTypes()
    {
        TemplateRenderer::getInstance()->display('@metademands/wizard/wizard_css.html.twig');

        $data   = self::countMetademandTypes();
        $config = Config::getInstance();

        // Normally done by front/wizard.form.php before the header, kept for the other callers
        $url = self::getAutoRedirectUrl(Metademand::STEP_INIT);
        if ($url !== null) {
            Html::redirect($url);
        }

        $entries = [];
        foreach ($data as $type => $typename) {
            $icon = "ti-share";
            if (!empty($config['icon_incident']) && $type == \Ticket::INCIDENT_TYPE) {
                $icon = $config['icon_incident'];
            }
            if (!empty($config['icon_request']) && $type == \Ticket::DEMAND_TYPE) {
                $icon = $config['icon_request'];
            }
            if (!empty($config['icon_problem']) && $type == "Problem") {
                $icon = $config['icon_problem'];
            }
            if (!empty($config['icon_change']) && $type == "Change") {
                $icon = $config['icon_change'];
            }

            $entries[] = [
                'url'        => PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?step=" . Metademand::STEP_LIST . "&meta_type=" . $type,
                'icon'       => $icon,
                'is_fa_icon' => str_contains($icon, 'fa-'),
                'name'       => $typename,
                // Plain text of the configuration, under the name of the type
                'comment'    => Config::getTypeComment($type),
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/metademand_types.html.twig', [
            'entries' => $entries,
        ]);
    }


    public static function showMostUsedMetademands($type)
    {
        TemplateRenderer::getInstance()->display('@metademands/wizard/most_used_metademands.html.twig', [
            'entries' => self::getMostUsedMetademandsEntries($type),
        ]);
    }

    /**
     * Metademands the current user created the most tickets from.
     *
     * @param int|string $type
     *
     * @return array<int, array<string, mixed>>
     */
    private static function getMostUsedMetademandsEntries($type): array
    {
        global $DB;

        switch ($type) {
            case \Ticket::INCIDENT_TYPE:
                $crit = [
                    'glpi_itilcategories.is_incident' => 1,
                    'glpi_itilcategories.entities_id' => $_SESSION["glpiactive_entity"],
                    'glpi_tickets.type' => $type,
                ];

                break;
            case \Ticket::DEMAND_TYPE:
                $crit = [
                    'glpi_itilcategories.is_request' => 1,
                    'glpi_itilcategories.entities_id' => $_SESSION["glpiactive_entity"],
                    'glpi_tickets.type' => $type,
                ];
                break;
            default:
                $crit = "";
                break;
        }
        if (Session::getCurrentInterface() != "central") {
            $crit['glpi_itilcategories.is_helpdeskvisible'] = 1;
        }
        $criteria = [
            'SELECT' => [
                'glpi_plugin_metademands_metademands.name',
                'glpi_plugin_metademands_metademands.id as plugin_metademands_metademands_id',
                'COUNT' => 'glpi_tickets.id AS count',
            ],
            'FROM' => 'glpi_tickets',
            'LEFT JOIN'       => [
                'glpi_itilcategories' => [
                    'ON' => [
                        'glpi_itilcategories' => 'id',
                        'glpi_tickets'          => 'itilcategories_id',
                    ],
                ],
                'glpi_plugin_metademands_tickets_metademands' => [
                    'ON' => [
                        'glpi_plugin_metademands_tickets_metademands' => 'tickets_id',
                        'glpi_tickets'          => 'id',
                    ],
                ],
                'glpi_plugin_metademands_metademands' => [
                    'ON' => [
                        'glpi_plugin_metademands_tickets_metademands' => 'plugin_metademands_metademands_id',
                        'glpi_plugin_metademands_metademands'          => 'id',
                    ],
                ],
            ],
            'WHERE'     => [
                'glpi_tickets.is_deleted'  => 0,
                'glpi_plugin_metademands_metademands.is_deleted'  => 0,
                'glpi_tickets.users_id_recipient'  => Session::getLoginUserID(),
                'NOT' => ['glpi_itilcategories.id' => 'NULL'],
            ],
            'GROUPBY'   => ['glpi_plugin_metademands_metademands.id'],
            'ORDERBY'    => 'count DESC',
            'LIMIT'    => 5,

        ];

        if (isset($crit) && !empty($crit)) {
            $criteria['WHERE'] = $criteria['WHERE'] + $crit;
        }

        $criteria['WHERE'] = $criteria['WHERE'] + getEntitiesRestrictCriteria(
            'glpi_tickets',
        );

        $iterator = $DB->request($criteria);

        $entries = [];
        foreach ($iterator as $row) {
            $meta = new Metademand();
            $meta->getFromDB($row['plugin_metademands_metademands_id']);
            $icon = Metademand::getDisplayIcon($meta->fields);

            $entries[] = [
                'url'        => PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?metademands_id=" . $row['plugin_metademands_metademands_id'] . "&step=" . Metademand::STEP_SHOW,
                'icon'       => $icon,
                'is_fa_icon' => str_contains($icon, 'fa-'),
                'name'       => $row['name'],
            ];
        }

        return $entries;
    }

    /**
     * @throws \GlpitestSQLError
     */
    public static function listMetademands($type)
    {
        TemplateRenderer::getInstance()->display('@metademands/wizard/wizard_css.html.twig');

        $config = Config::getInstance();
        $meta   = new Metademand();

        if ($config['display_type'] != 1) {
            // METADEMAND list
            $options['display_emptychoice'] = true;
            $options['type'] = $type;
            $data = $meta->listMetademands(false, $options);

            TemplateRenderer::getInstance()->display('@metademands/wizard/metademands_list.html.twig', [
                'display_cards' => false,
                'meta_type'     => $type,
                'step_show'     => Metademand::STEP_SHOW,
                'metademands'   => $data,
            ]);
            return;
        }

        $metademands = self::selectMetademands(false, "", $type);

        if (count($metademands) == 1) {
            // Normally done by front/wizard.form.php before the header, kept for the other callers
            $url = self::getAutoRedirectUrl(Metademand::STEP_LIST, $type);
            if ($url !== null) {
                Html::redirect($url);
            }
            return;
        }
        if (count($metademands) < 1) {
            return;
        }

        $most_used = [];
        if ($config['see_top'] && ($type == \Ticket::INCIDENT_TYPE || $type == \Ticket::DEMAND_TYPE)) {
            $most_used = self::getMostUsedMetademandsEntries($type);
        }

        $entries = [];
        foreach ($metademands as $id => $name) {
            $current = new Metademand();
            if (!$current->getFromDB($id)) {
                continue;
            }

            if (empty($name_meta = Metademand::displayField($current->getID(), 'name'))) {
                $name_meta = $current->getName();
            }

            $comment_meta = Metademand::displayField($current->getID(), 'comment');
            if (empty($comment_meta) && !empty($current->fields['comment'])) {
                $comment_meta = $current->fields['comment'];
            }

            // Its own icon, unless a Font Awesome one: then the one configured for the type
            $icon = Metademand::getDisplayIcon(['type' => $type] + $current->fields);

            if (!empty($own_icon_color = Metademand::getIconColor($current->fields))) {
                $icon_color = "color:color-mix(in srgb, transparent, " . $own_icon_color . " var(--tblr-link-opacity, 100%))";
            } else {
                // The primary colour of the palette: the one of the navbar is white on a dark
                // menu, and the tile of the card is tinted from this colour
                $icon_color = "color:var(--tblr-primary)";
            }

            $drafts_label = "";
            if ($config['use_draft']) {
                $count_drafts = Draft::countDraftsForUserMetademand(
                    Session::getLoginUserID(),
                    $id,
                );
                if ($count_drafts > 0) {
                    $drafts_label = sprintf(
                        _n('You have %d draft', 'You have %d drafts', $count_drafts, 'metademands'),
                        $count_drafts,
                    );
                }
            }

            $entries[] = [
                'url'          => PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php?metademands_id=" . $id . "&step=" . Metademand::STEP_SHOW,
                'tooltip'      => RichText::getTextFromHtml($comment_meta),
                'icon'         => $icon,
                'is_fa_icon'   => str_contains($icon, 'fa-'),
                'icon_color'   => $icon_color,
                'name'         => $name_meta,
                // Rich HTML comment, sanitized by |safe_html.
                'comment'      => (string) $comment_meta,
                'drafts_label' => $drafts_label,
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/metademands_list.html.twig', [
            'display_cards' => true,
            'meta_type'     => $type,
            'most_used'     => $most_used,
            'entries'       => $entries,
        ]);
    }

    /**
     * @param       $metademands_id
     * @param       $step
     * @param bool $preview
     *
     * @param array $options
     *
     * @throws \GlpitestSQLError
     */
    public static function showMetademands(
        $metademands_id,
        $step,
        $current_ticket,
        $meta_validated,
        $preview = false,
        $options = [],
        $seeform = false,
        $block = 0
    ) {
        $parameters = ['itilcategories_id' => 0, 'defaultvalues' => []];

        // if given parameters, override defaults
        foreach ($options as $key => $value) {
            if (isset($parameters[$key])) {
                $parameters[$key] = $value;
            }
        }

        $metademands = new Metademand();
        $metademands_data = Metademand::constructMetademands($metademands_id);
        $metademands->getFromDB($metademands_id);

        $_SESSION['metademands_hide'] = [];

        $has_data = count($metademands_data) > 0;
        $see_summary = 0;
        $forms = "";
        $show_actions = false;
        $actions_margin = false;
        $show_print = false;

        if ($has_data) {
            if (isset($metademands->fields['is_basket']) && $metademands->fields['is_basket'] == 1) {
                $see_summary = 1;
            }

            // The form itself is still assembled by the legacy constructForm() echo chain:
            // capture it so the template only has to place the resulting fragment.
            ob_start();
            foreach ($metademands_data as $form_step => $data) {
                if ($form_step == $step) {
                    foreach ($data as $form_metademands_id => $line) {
                        $fields = $line['form'];
                        foreach ($fields as $fid => $field) {
                            if (isset($parameters['defaultvalues'][$fid])) {
                                // A value of the URL, displayed by its name: one the dropdown of
                                // the field offers only
                                $fields[$fid]['value'] = Metademand::filterOfferedValue(
                                    $field,
                                    $parameters['defaultvalues'][$fid],
                                    is_array($parameters['defaultvalues']) ? $parameters['defaultvalues'] : [],
                                );
                            }
                        }
                        // A field prefilled with one of the parent meta-demand: neither a value of
                        // the URL nor one already in session (draft, previous step) wins over it
                        foreach ($fields as $fid => $field) {
                            if ((int) ($field['parent_fields_id'] ?? 0) <= 0
                                || isset($parameters['defaultvalues'][$fid])
                                || array_key_exists($fid, $_SESSION['plugin_metademands'][$metademands_id]['fields'] ?? [])) {
                                continue;
                            }
                            $prefill = Field::getParentPrefillValue($field);
                            if ($prefill === null) {
                                continue;
                            }
                            $prefill['value'] = Metademand::filterOfferedValue(
                                $field,
                                $prefill['value'],
                                [],
                            );
                            if ($prefill['value'] === null || $prefill['value'] === '' || $prefill['value'] === []) {
                                continue;
                            }
                            $fields[$fid]['value'] = $prefill['value'];
                            // The widgets read the session too
                            $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fid] = $prefill['value'];
                            if (isset($prefill['value-2'])) {
                                $fields[$fid]['value-2'] = $prefill['value-2'];
                                $_SESSION['plugin_metademands'][$metademands_id]['fields'][$fid . '-2'] = $prefill['value-2'];
                            }
                        }
                        if ($block > 0) {
                            $fieldsbyblock = [];
                            foreach ($fields as $fid => $field) {
                                if ($field['rank'] == $block) {
                                    $fieldsbyblock[] = $fields[$fid];
                                }
                            }
                            $fields = $fieldsbyblock;
                        }

                        self::constructForm(
                            $metademands_id,
                            $metademands_data,
                            $step,
                            $fields,
                            $preview,
                            $parameters['itilcategories_id'],
                            $seeform,
                            $current_ticket,
                            $meta_validated,
                        );

                        if ($seeform == 0) {
                            unset($_SESSION['plugin_metademands'][$metademands_id]['fields']);
                        }
                        TemplateRenderer::getInstance()->display('@metademands/wizard/hidden_inputs.html.twig', [
                            'inputs' => [
                                'form_metademands_id' => $form_metademands_id,
                                'is_private'          => 1,
                            ],
                        ]);
                    }
                }
            }
            $forms = ob_get_clean();

            $show_actions = !$preview && (!$seeform
                    || (isset($options['resources_id'])
                        && $options['resources_id'] > 0)
                    || ($current_ticket > 0
                        && ((!$meta_validated
                                && $metademands->fields['can_update'] == true)
                            || ($meta_validated
                                && $metademands->fields['can_clone'] == true))
                        && Session::haveRight(Profile::RIGHT_UPDATEMETA, READ)));
            $actions_margin = ($see_summary == 0);

            $show_print = !$preview
                && isset($metademands->fields['step_by_step_mode'])
                && $metademands->fields['step_by_step_mode'] == 0
                && $see_summary == 0;
        }

        $conditions_params = $has_data
            ? self::getConditionsParams($metademands)
            : ['use_condition' => false, 'show_button' => 1];

        TemplateRenderer::getInstance()->display('@metademands/wizard_metademands.html.twig', [
            'has_data'            => $has_data,
            'forms'               => $forms,
            'metademands_id'      => $metademands_id,
            'show_actions'        => $show_actions,
            'actions_margin'      => $actions_margin,
            'ancestor_tickets_id' => $options['ancestor_tickets_id'] ?? null,
            'show_print'          => $show_print,
            // Layout of public/scripts/wizard_layout.js (summary, stepper, yes / no buttons):
            // neither in the preview of the "Wizard creation" tab nor for a basket, whose
            // summary is its own
            'enhanced_layout'     => $has_data && !$preview && $see_summary == 0,
            // A request being filled, not one consulted: its mandatory fields hold the send button
            'can_send'            => $has_data && !$preview && !$seeform,
            // The request is sent only when it meets the conditions of the metademand: the
            // layout then explains the send button the conditions hide
            'use_conditions'      => $has_data && !$preview && !$seeform
                && (bool) $conditions_params['use_condition'],
            // 0: the send button needs the conditions met ("Hidden unless"), 1: the conditions
            // met hide it ("Displayed unless"); read by the partial check of the steps
            'conditions_show_button' => (int) $conditions_params['show_button'],
            'conditions_url'      => PLUGIN_METADEMANDS_WEBDIR . '/ajax/condition.php',
        ]);
    }


    /**
     * @param Metademand    $metademands
     * @param bool          $preview
     * @param bool|int      $seeform
     * @param int           $current_ticket
     * @param bool|int      $meta_validated
     * @param Stepform|null $held step form the current user holds, which keeps the request step
     *                            by step (Configstep::isStepByStepActive())
     * @param array<string, mixed>|null $route the route of the request (Step::getRoute()) the
     *                            wizard renders, step by step only
     *
     * @return array<string, mixed>
     */
    public static function getDefaultParams($metademands, $preview, $seeform, $current_ticket, $meta_validated, ?Stepform $held = null, ?array $route = null)
    {

        $root_doc = PLUGIN_METADEMANDS_WEBDIR;

        $see_summary = $metademands->fields['is_basket'] == 1 ? 1 : 0;

        $edit_model = $_SESSION['plugin_metademands'][$metademands->fields['id']]['edit_model'] ?? 0;

        $use_model = $_SESSION['plugin_metademands'][$metademands->fields['id']]['use_model'] ?? 0;

        $listStepBlocks = [];

        // First settings row: a duplicate no longer throws (getFromDBByCrit())
        $step_config = Configstep::getRow((int) $metademands->getID());
        $use_as_step = Configstep::isStepByStepActive($metademands, (bool) $preview, $held) ? 1 : 0;

        // The route the server judges the request on (Step::getRoute()): the blocks of the actor,
        // the tab it starts at (the block of the step form, never one the request names) and the
        // tabs before it, filled by the previous actors and shown read only
        $route_valid      = $use_as_step == 1 && is_array($route) && !empty($route['valid']);
        $block_id         = $route_valid ? (int) $route['start'] : 0;
        $step_start_block = $block_id;
        $locked_blocks    = $route_valid && $held !== null ? array_map('intval', $route['locked_tabs'] ?? []) : [];

        if ($use_as_step == 1) {
            $listStepBlocks = $route_valid
                ? array_map('intval', $route['mine'] ?? [])
                : Step::defineStepblocks($metademands->fields['id']);
        }

        $havenextuser = $step_config !== null;
        // A request already sent is updated when forwarded again; no draft of it
        $updatestepform = $held !== null ? 1 : 0;
        $changestepbystepoption = false;

        if ($metademands->fields['step_by_step_mode'] == 1) {
            $metademandsconfigsteps = new Configstep();
            foreach ($metademandsconfigsteps->find(['plugin_metademands_metademands_id' => $metademands->fields['id']]) as $row) {
                if ($row['change_step_by_step_option'] == 1) {
                    $changestepbystepoption = true;
                }
            }
        }

        $fields = new Field();
        $fields_data = $fields->find(['plugin_metademands_metademands_id' => $metademands->fields['id']]);

        // Batch-load related data for all fields of this metademand (3 queries total instead of 3N)
        $all_field_ids = array_column(is_array($fields_data) ? $fields_data : [], 'id');
        FieldParameter::preloadForFields($all_field_ids);
        FieldCustomvalue::preloadForFields($all_field_ids);
        FieldOption::preloadForFields($all_field_ids);

        $all_meta_fields = [];
        if (is_array($fields_data) && count($fields_data) > 0) {
            foreach ($fields_data as $data) {
                $translated = Field::displayField($data['id'], 'name');
                $label = $translated !== '' ? $translated : ($data['name'] ?? '');
                $fp_data = FieldParameter::getFromStaticCache((int) $data['id']);
                $all_meta_fields[$data['id']] = ($fp_data !== null && $fp_data !== false
                    && isset($fp_data['hide_title']) && $fp_data['hide_title'] == 1)
                    ? Field::getFieldTypesName($data['type'])
                    : $label;
            }
        }

        // Defence in depth: both callers normalize their input now, but this method is the
        // sink that builds the query string finally embedded in JavaScript, so it must not
        // depend on them. The @param int above is declarative only, nothing enforced it.
        $current_ticket = (int) $current_ticket;
        $paramUrl = "";
        if ($current_ticket > 0 && !$meta_validated) {
            $paramUrl = "current_ticket_id=$current_ticket&meta_validated=" . (int) $meta_validated . "&";
        }

        $metaparams['root_doc'] = $root_doc;
        $metaparams['ID'] = $metademands->fields['id'];
        $metaparams['edit_model'] = $edit_model;
        $metaparams['use_model'] = $use_model;
        $metaparams['useconfirm'] = $metademands->fields['use_confirm'];
        $metaparams['is_order'] = $metademands->fields['is_order'];
        // Plain values: validateScript() hands them to wizard/form_params.html.twig,
        // which JSON-encodes the whole set into an attribute escaped by Twig.
        $metaparams['confirmmsg'] = __("You have not entered any values. Is this normal?", 'metademands');
        $metaparams['nameform'] = $metademands->fields['name']
            . "_" . $_SESSION['glpi_currenttime'] . "_" . $_SESSION['glpiID'];
        // public/scripts/metademands.js concatenates this value into a URL.
        $metaparams['paramUrl'] = $paramUrl;
        if ($metademands->fields['can_update'] == 1 && !$meta_validated) {
            $metaparams['seeform'] = 0;
        } else {
            $metaparams['seeform'] = $seeform;
        }

        //MSG
        $metaparams['alert'] = __('Thanks to fill mandatory fields', 'metademands');
        $metaparams['alert_regex'] = __("These fields don\'t respect regex", 'metademands');
        //End MSG

        //Use as step parameters
        $metaparams['use_as_step'] = $use_as_step;
        $metaparams['listStepBlocks'] = $listStepBlocks;
        //For multi User forms
        $metaparams['havenextuser'] = $havenextuser;
        $metaparams['updatestepform'] = $updatestepform;
        $metaparams['changestepbystepoption'] = $changestepbystepoption;
        //End For multi User forms

        //End Use as step parameters

        //Basket parameters
        $metaparams['see_summary'] = $see_summary;
        //End Basket parameters

        //For alert for validate script
        $metaparams['json_all_meta_fields'] = $all_meta_fields;



        //For block as tab ?
        $metaparams['block_id'] = $block_id;
        // The tab the actor starts at, and those before it the previous actors filled
        $metaparams['step_start_block'] = $step_start_block;
        $metaparams['locked_blocks'] = $locked_blocks;

        return $metaparams;
    }

    /**
     * Titles of the #nextBtn button, keyed by kind. The button carries them as JSON,
     * plugin_metademands_wizard_setNextBtnTitle() of public/scripts/metademands.js
     * builds the icons and the label from a kind: no markup travels in a script.
     *
     * Each title is {before: icon class, label: plain text, after: icon class}.
     * - next:              default "Next" title of the step-by-step mode
     * - submit:            last tab, depends on the metademand (order, basket, child metademands)
     * - submitstep:        hands the form to another user / group
     * - post:              set by the fields which trigger a task
     * - savenext:          "Next" variant of the basket and object fields
     * - conditions_submit: title the conditions compare the button with; unlike submit,
     *                      it ignores the basket and the child metademands win over the order
     *
     * @param Metademand $metademands
     *
     * @return array<string, array{before: string, label: string, after: string}>
     */
    public static function getButtonTitles($metademands)
    {
        $floppy = 'ti ti-device-floppy';
        $next   = ['before' => '', 'label' => __('Next', 'metademands'), 'after' => 'ti ti-chevron-right'];
        $post   = ['before' => 'ti ti-sparkles', 'label' => _x('button', 'Save & Post', 'metademands'), 'after' => ''];
        $has_childs = count(MetademandTask::getChildMetademandsToCreate($metademands->fields['id'])) > 0;
        $is_order   = $metademands->fields['is_order'] == 1;

        $submit = $post;
        if ($has_childs) {
            $submit = ['before' => $floppy] + $next;
        }
        if ($is_order) {
            $submit = ['before' => 'ti ti-plus', 'label' => _x('button', 'Add to basket', 'metademands'), 'after' => ''];
        }
        if ($metademands->fields['is_basket'] == 1) {
            $submit['label'] = _x('button', 'See basket summary & send it', 'metademands');
            $submit['after'] = '';
        }

        $conditions_submit = $post;
        if ($is_order) {
            $conditions_submit = ['before' => 'ti ti-plus', 'label' => _x('button', 'Add to basket', 'metademands'), 'after' => ''];
        }
        if ($has_childs) {
            $conditions_submit['label'] = $next['label'];
            $conditions_submit['after'] = $next['after'];
        }

        return [
            'next'              => $next,
            'submit'            => $submit,
            'submitstep'        => ['before' => $floppy, 'label' => _x('button', 'Save & send to another user / group', 'metademands'), 'after' => ''],
            'post'              => $post,
            'savenext'          => ['before' => $floppy] + $next,
            'conditions_submit' => $conditions_submit,
        ];
    }

    public static function getConditionsParams($metademands)
    {

        $root_doc = PLUGIN_METADEMANDS_WEBDIR;
        $metaparams['root_doc'] = $root_doc;


        $use_condition = false;

        $show_rule = $metademands->fields['show_rule'];

        if ($show_rule != Condition::SHOW_RULE_ALWAYS) {
            // Conditions on active fields only (Condition::conditionsTab())
            if (count(Condition::conditionsTab((int) $metademands->fields['id'])) > 0) {
                $use_condition = true;
            }
        }

        //Condition params
        $metaparams['use_condition'] = $use_condition;
        $metaparams['show_rule'] = $show_rule;

        $metaparams['show_button'] = 1;
        if ($show_rule == Condition::SHOW_RULE_HIDDEN) {
            $metaparams['show_button'] = 0;
        }
        $metaparams['use_richtext'] = 0;
        $richtext_id = [];

        $richtext_fields = getAllDataFromTable(
            "glpi_plugin_metademands_fields",
            ['plugin_metademands_metademands_id' => $metademands->fields['id'], 'type' => 'textarea'],
        );
        foreach ($richtext_fields as $f) {
            $fieldparameter = new FieldParameter();
            if ($fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $f['id']])) {
                if ($fieldparameter->fields['use_richtext'] == 1) {
                    $metaparams['use_richtext'] = 1;
                    $richtext_id[] = $f['id'];
                }
            }
        }
        $metaparams['richtext_id'] = json_encode($richtext_id, JSON_HEX_TAG | JSON_HEX_AMP);

        //End Condition params
        return $metaparams;
    }


    /**
     * Display a metademand's content
     * @param $metademands_id int Metademand id, metademand to display
     * @param array $lines array of Field which need to be displayed
     * @param       $metademands_data
     * @param bool $preview
     * @param int $itilcategories_id
     */
    public static function constructForm(
        $metademands_id,
        $metademands_data,
        $step,
        $lines = [],
        $preview = false,
        $itilcategories_id = 0,
        $seeform = false,
        $current_ticket = 0,
        $meta_validated = 1,
        $draft_id = 0,
        $draft_name = ""
    ) {
        $metademands = new Metademand();
        $metademands->getFromDB($metademands_id);

        //Redirected after end user Step
        $user_id = Session::getLoginUserID();
        // PLUGIN_METADEMANDS_WEBDIR already starts with root_doc (setup.php)
        $url = PLUGIN_METADEMANDS_WEBDIR . "/front/wizard.form.php";
        if (isset($_SESSION['plugin_metademands_step'][$user_id]['redirect_wizard'])) {
            if (Plugin::isPluginActive('servicecatalog')
                && Session::haveRight(Profile::RIGHT_SERVICECATALOG, READ)) {
                if (method_exists(ServiceCatalogConfig::class, 'getMultiEntityRedirection') && ServiceCatalogConfig::getConfig()->getMultiEntityRedirection()) {
                    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php?changeactiveentity");
                } elseif (Session::haveRight(Profile::RIGHT_SERVICECATALOG_REDIRECT_ON_MENU, READ)) {
                    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
                } else {
                    $type = $metademands->fields['type'];
                    if ($type > 0) {
                        $url = PLUGIN_SERVICECATALOG_WEBDIR . "/front/choosecategory.form.php?type=$type&level=1";
                    } else {
                        $url = PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php";
                    }
                }
            }
            unset($_SESSION['plugin_metademands_step'][$user_id]);
            Html::redirect($url);
        }
        $debug = (isset($_SESSION['glpi_use_mode'])
        && $_SESSION['glpi_use_mode'] == Session::DEBUG_MODE ? true : false);

        // A step form of the session is filled by its holder only (Stepform::isHeldBy()): its last
        // sender, a former actor, a session still carrying a request forwarded since leave it
        $session_stepforms_id = $_SESSION['plugin_metademands'][$metademands_id]['plugin_metademands_stepforms_id'] ?? 0;
        $held = Stepform::getHeldStepform(
            (int) $metademands_id,
            is_scalar($session_stepforms_id) ? (int) $session_stepforms_id : 0,
        );
        if (!empty($session_stepforms_id) && $held === null && !$preview) {
            unset($_SESSION['plugin_metademands'][$metademands_id]);
            Session::addMessageAfterRedirect(__('You do not have access to the form', 'metademands'), false, ERROR);
            Html::redirect($url);
        }
        $lineForStepByStep = [];
        $data_form = [];

        // fields arranged by their ranks
        $allfields = [];
        foreach ($lines as $fields) {
            if (array_key_exists($fields["rank"], $allfields)) {
                $allfields[$fields["rank"]][] = $fields;
            } else {
                $allfields[$fields["rank"]] = [$fields];
            }
        }

        // Sub-blocks: the blocks an option opens inside the block of its field, the same
        // answer as the server checks of the steps (Step::getTabBlocks())
        $subblocks = array_values(array_diff(array_keys($allfields), Step::getTabBlocks($lines)['tabs']));
        $subblocks_data = [];
        // Once every sub-block is known: a sub-block may come before the block opening it
        foreach ($allfields as $blockid => $blockfields) {
            foreach ($blockfields as $value) {
                if (in_array((int) $value['rank'], $subblocks, true)) {
                    $subblocks_data[$value['rank']][] = $value;
                }
            }
        }

        $stepConfig = new Configstep();
        if (countElementsInTable("glpi_plugin_metademands_configsteps", ['plugin_metademands_metademands_id' => $metademands_id]) > 1) {
            $stepConfig->deleteByCriteria(['plugin_metademands_metademands_id' => $metademands_id]);
            $stepConfig->add(['plugin_metademands_metademands_id' => $metademands_id]);
            TemplateRenderer::getInstance()->display('@metademands/wizard/alert.html.twig', [
                'message' => __('There was a problem. The step-by-step mode configuration was reset', 'metademands'),
                'level'   => 'warning',
            ]);
        }
        $step_config = Configstep::getRow((int) $metademands_id);

        // A request the current user holds stays step by step on any interface
        $use_as_step = Configstep::isStepByStepActive($metademands, (bool) $preview, $held) ? 1 : 0;

        // The route of the request as the server judges it (Step::getRoute()), from the values the
        // previous actors stored only: the browser follows the answers of the actor live. The tabs
        // before its start were filled by the previous actors: shown read only, as stored.
        $route       = null;
        $locked_tabs = [];
        if ($use_as_step == 1) {
            $route_form = $metademands_data[Metademand::STEP_SHOW][$metademands_id]['form'] ?? null;
            $route_form = is_array($route_form) ? $route_form : $lines;
            $stored     = $held === null ? [] : Stepform_Value::getStoredValues((int) $held->getID());
            $route      = Step::getRoute((int) $metademands_id, $route_form, $held, $stored, [], (int) $user_id);
            if (!$route['valid']) {
                // A request sent at a block the form no longer has: neither forwarded nor created
                // from here (Step::nextUser(), Step::prepareCreation())
                TemplateRenderer::getInstance()->display('@metademands/wizard/alert.html.twig', [
                    'message' => __('There is a problem with the setup', 'metademands'),
                    'level'   => 'warning',
                ]);
            } elseif ($held !== null) {
                // The information of the form (block 0) is no block a previous actor filled: shown as
                // is, neither marked nor inert
                $has_information = in_array('forminformation', array_column(array_filter($route_form, 'is_array'), 'type'), true);
                $locked_tabs     = array_values(array_filter(
                    array_map('intval', $route['locked_tabs']),
                    static fn(int $tab): bool => !($has_information && $tab === Forminformation::BLOCK),
                ));
                $route['locked_tabs'] = $locked_tabs;
                foreach ($route_form as $key => $field) {
                    $host = is_array($field) && isset($field['rank']) ? ($route['hosts'][(int) $field['rank']] ?? null) : null;
                    if ($host === null || $host >= $route['start']) {
                        continue;
                    }
                    $fields_id = (int) ($field['id'] ?? $key);
                    // What the session holds for a locked field (a former visit, a value posted since,
                    // emptied once rendered by showMetademands()) gives way to the stored value: an
                    // upload is stored by its name only, nothing to show
                    foreach ([$fields_id, $fields_id . '-2'] as $value_key) {
                        if (array_key_exists($value_key, $stored) && ($field['type'] ?? '') !== 'upload') {
                            $_SESSION['plugin_metademands'][$metademands_id]['fields'][$value_key] = $stored[$value_key];
                            $data_form[$value_key] = $stored[$value_key];
                        } else {
                            unset($_SESSION['plugin_metademands'][$metademands_id]['fields'][$value_key]);
                        }
                    }
                    // The "Previous data edited" dialog: the answers of the locked blocks, as stored
                    $lineForStepByStep[$fields_id] = $field;
                }
            }
        }

        $see_summary = 0;
        if (isset($metademands->fields['is_basket'])
            && $metademands->fields['is_basket'] == 1) {
            $see_summary = 1;
        }

        $hidden_blocks = [];
        $all_hidden_blocks = [];


        $columns = 2;
        $cpt = 0;

        $basketline = new Basketline();
        $basket_lines = $basketline->find([
            'plugin_metademands_metademands_id' => $metademands_id,
            'users_id' => Session::getLoginUserID(),
        ]);
        if (count($basket_lines) > 0 && !$preview) {
            // The #submitjob handler moved to public/scripts/wizard_form.js; it reads the endpoint
            // from the data attribute carried by the alert.
            TemplateRenderer::getInstance()->display('@metademands/wizard/form_basket_alert.html.twig', [
                'basket_url'  => PLUGIN_METADEMANDS_WEBDIR . '/ajax/createmetademands.php?metademands_id='
                    . (int) $metademands->fields['id'] . '&step=2',
            ]);
        }

        if (count($lines)) {
            $tabs = null;
            if ($use_as_step == 0) {
                $cpt = 1;
            }
            // The Enter key handler moved to public/scripts/wizard_form.js, delegated on #meta-form
            // so that it survives the Ajax reinjection of the wizard.

            $metaparams = self::getDefaultParams($metademands, $preview, $seeform, $current_ticket, $meta_validated, $held, $route);

            $metaconditionsparams = self::getConditionsParams($metademands);

            $is_basket = $metademands->fields['is_basket'] == 1;

            $displayBlocksAsTab = 0;
            if ($metademands->fields['step_by_step_mode'] == 1
                && (int) ($step_config['see_blocks_as_tab'] ?? 0) === 1) {
                $displayBlocksAsTab = 1;
            }
            //Prepare subblocks
            if (!$preview) {
                if (count($subblocks) > 0) {
                    foreach ($subblocks as $subblock) {
                        unset($allfields[$subblock]);
                    }
                }
            }


            if ($metademands->fields['step_by_step_mode'] == 1
                && $displayBlocksAsTab == 1  && !$preview) {
                foreach ($metaparams as $key => $val) {
                    if (isset($metaparams[$key])) {
                        $$key = $metaparams[$key];
                    }
                }

                foreach ($metaconditionsparams as $key => $val) {
                    if (isset($metaconditionsparams[$key])) {
                        $$key = $metaconditionsparams[$key];
                    }
                }

                // The tab bootstrap (hash, sessionStorage and shown.bs.tab) moved to
                // public/scripts/wizard_form.js. The window.metademandparams block that used to be
                // emitted here was dead: validateScript() resets that object further down, so every
                // value assigned at this point was overwritten before any script could read it.

                $blocks = [];
                foreach ($allfields as $blockid => $blockfields) {
                    $i = 0;

                    // The information of the form: its tab is named by its label
                    if (self::isFormInformationBlock((int) $blockid, $blockfields)) {
                        $information = $blockfields[array_search('forminformation', array_column($blockfields, 'type'), true)];
                        $name = Field::displayField($information['id'], 'name') ?: (string) $information['name'];
                        $blocks[$blockid] = trim($name) !== '' ? $name : Forminformation::getTypeName(1);
                        continue;
                    }

                    foreach ($blockfields as $value) {
                        if ($value['type'] == 'title-block' && $value['rank'] == $blockid) {
                            $i++;
                            if ($i > 0) {
                                $name = empty(Field::displayField($value['id'], 'name')) ? $value['name'] : Field::displayField($value['id'], 'name');
                                // The number of the block first, for the designer
                                if ($debug || $preview) {
                                    $name = "#$blockid | " . $name;
                                }
                                $blocks[$blockid] = $name;
                            }
                        }
                        if ($i == 0) {
                            $title = __('Block', 'metademands') . " " . $value['rank'];
                            $blocks[$blockid] = $title;
                        }
                    }
                }
                if (count($blocks) > 0) {
                    // A tab is hidden as soon as one field option of this meta-demand hides its
                    // block. The legacy loop asked the very same question with two queries per
                    // block, so the answer is resolved once here. The preview never gets here
                    // (tabs are only built outside it, see above), so it hides no tab.
                    $hidden_tabs = [];
                    $field = new Field();
                    // The options of an inactive field hide no tab
                    $meta_fields_ids = array_column(
                        $field->find(['plugin_metademands_metademands_id' => $metademands->getID(), 'is_active' => 1]),
                        'id',
                    );
                    if (count($meta_fields_ids) > 0) {
                        $fieldopt = new FieldOption();
                        foreach ($fieldopt->find([
                            'plugin_metademands_fields_id' => $meta_fields_ids,
                            'hidden_block' => ['>', 0],
                        ]) as $opt) {
                            $hidden_tabs[] = (int) $opt['hidden_block'];
                        }
                    }

                    $tab_blocks = [];
                    foreach ($blocks as $idblock => $nameblock) {
                        $tab_blocks[(int) $idblock] = $nameblock;
                    }

                    // The block names come from the designer-defined title-block fields: Twig
                    // escapes them as element text (stored XSS). The scroll handlers live in
                    // public/scripts/wizard_form.js.
                    $tabs = [
                        'blocks'        => $tab_blocks,
                        'hidden_blocks' => $hidden_tabs,
                        'block_id'      => (int) $block_id,
                        // Filled by the previous actors: consulted read only
                        'locked_blocks' => $locked_tabs,
                    ];
                }
            }
            $use_model = $_SESSION['plugin_metademands'][$metademands->fields['id']]['use_model'] ?? 0;

            $blocks_html = [];
            foreach ($allfields as $block => $line) {
                // A block hidden by a field option stays out of the step wrapper, the way the
                // legacy loop did: .tab-step hides its content until the step flow opens it.
                $in_step = ($use_as_step == 1 && !in_array($block, $all_hidden_blocks));
                if ($in_step) {
                    $cpt++;
                }

                // A tab before the start of the route, with the sub-blocks it renders: the answers
                // of the previous actors, shown in place but read only
                $locked = $in_step && in_array((int) $block, $locked_tabs, true);

                ob_start();
                self::displayBlockContent($metademands, $metademands_data, $preview, $block, $line, $subblocks_data, $itilcategories_id, $use_model, $locked);
                $blocks_html[] = ['in_step' => $in_step, 'locked' => $locked, 'html' => trim((string) ob_get_clean())];
            }

            // The .tab-nostep wrapper, the basket flag, the Ajax loader and the block tab bar
            // are emitted by the same template as the blocks themselves: they all belong to the
            // same wrapper, which used to be opened and closed by two `echo` several hundred
            // lines apart.
            TemplateRenderer::getInstance()->display('@metademands/wizard/form_blocks.html.twig', [
                'blocks'              => $blocks_html,
                'wrap_nostep'         => $use_as_step == 0,
                'is_basket'           => $is_basket,
                'tabs'                => $tabs,
            ]);

            if (!$preview) {
                //$metademands->fields['is_order'] == 0
                //                &&
                //TO DROP ?
                //                (isset($options['resources_id'])
                //                    && $options['resources_id'] > 0)
                if ($seeform == 0 && $current_ticket > 0
                    && (((!$meta_validated
                            && !$metademands->fields['can_update'])
                        || ($meta_validated
                            && !$metademands->fields['can_clone']))
                    || !Session::haveRight(Profile::RIGHT_UPDATEMETA, READ))) {
                    Session::addMessageAfterRedirect(__("You don't have the right to modify this form or the metademand don't accept form modifications", 'metademands'), false, ERROR);
                    Html::back();
                }
                $config = Config::getInstance();
                $use_draft = $config['use_draft'] && $draft_id == 0;

                $cancel_form = null;
                if (Session::haveRight(Profile::RIGHT_CANCELFORM, READ)
                    && isset(
                        $_SESSION['plugin_metademands'][$metademands->getID()]['plugin_metademands_stepforms_id'],
                    )) {
                    $cancel_form = [
                        'url'             => PLUGIN_METADEMANDS_WEBDIR . "/front/stepform.form.php",
                        'stepforms_id'    => (int) $_SESSION['plugin_metademands'][$metademands->getID()]['plugin_metademands_stepforms_id'],
                    ];
                }

                TemplateRenderer::getInstance()->display('@metademands/wizard/form_nav_buttons.html.twig', [
                    'use_as_step'       => $use_as_step,
                    'use_draft'         => $use_draft,
                    'draft_mode'        => Draft::DEFAULT_MODE,
                    // A free table shows the draft button with its first line only
                    'has_freetable'     => countElementsInTable(Field::getTable(), [
                        'plugin_metademands_metademands_id' => $metademands->getID(),
                        'type'                              => 'freetable',
                        'is_active'                         => 1,
                    ]) > 0,
                    'cancel_form'       => $cancel_form,
                    'show_step_circles' => $see_summary == 0 && $displayBlocksAsTab == 0,
                    'step_count'        => $cpt,
                    'button_titles'     => self::getButtonTitles($metademands),
                ]);

                // The answers of the locked blocks, as the previous actors stored them
                if ($held !== null && !empty($data_form)) {
                    $parent_fields = Metademand::formatFields(
                        $lineForStepByStep,
                        $metademands_id,
                        [$metademands_id => $data_form],
                        [],
                    );
                    // The dialog markup moved to a template: Twig escapes the requester
                    // supplied name and public/scripts/wizard_form.js opens the dialog, so
                    // nothing is concatenated into a JavaScript string literal any more.
                    $previousUser = new User();
                    $user_label = '';
                    $user_name = '';
                    if ($previousUser->getFromDBByCrit(['id' => $held->fields['users_id']])) {
                        $user_label = __('Previous user', 'metademands');
                        $user_name = trim(
                            $previousUser->fields['realname'] . ' ' . $previousUser->fields['firstname'],
                        );
                    }

                    TemplateRenderer::getInstance()->display('@metademands/wizard/form_previous_data.html.twig', [
                        'title' => __('Previous data edited', 'metademands'),
                        'user_label' => $user_label,
                        'user_name' => $user_name,
                        'content' => $parent_fields['content'],
                    ]);
                }

                // The step form verified as held: the session one is never echoed as such
                if ($held !== null) {
                    TemplateRenderer::getInstance()->display('@metademands/wizard/hidden_inputs.html.twig', [
                        'inputs' => [
                            'plugin_metademands_stepforms_id' => (int) $held->getID(),
                        ],
                    ]);
                }

                // #modalgroupspan and the Bootstrap confirmation modal are pure markup: they moved
                // to a template so Twig escapes their labels.
                TemplateRenderer::getInstance()->display('@metademands/wizard/form_confirm_modal.html.twig');
                self::validateScript($metaparams, $metaconditionsparams);
            }

            if ($draft_id != 0) {
                // The update / delete handlers moved to public/scripts/wizard_form.js. Their
                // configuration, the requester supplied draft name included, now travels as data
                // attributes instead of being concatenated into a JavaScript string literal.
                TemplateRenderer::getInstance()->display('@metademands/wizard/form_draft_buttons.html.twig', [
                    'draft_id'       => (int) $draft_id,
                    'draft_name'     => (string) $draft_name,
                    'metademands_id' => (int) $metademands_id,
                    'users_id'       => (int) Session::getLoginUserID(),
                    'add_url'        => PLUGIN_METADEMANDS_WEBDIR . '/ajax/adddraft.php',
                    'delete_url'     => PLUGIN_METADEMANDS_WEBDIR . '/ajax/deletedraft.php',
                    'draft_form_url' => PLUGIN_METADEMANDS_WEBDIR . '/front/draft.form.php',
                    'draft_list_url' => PLUGIN_METADEMANDS_WEBDIR . '/front/draft.php',
                ]);
            }
        } else {
            TemplateRenderer::getInstance()->display('@metademands/wizard/no_results.html.twig');
        }
    }


    /**
     * Render one block of the wizard: its title field, the fields it holds and the
     * sub-blocks a field option opens inside this very same block.
     *
     * @param Metademand $metademands
     * @param array      $metademands_data
     * @param bool       $preview
     * @param int        $block
     * @param array      $line
     * @param array      $subblocks_data
     * @param int        $itilcategories_id
     * @param int        $use_model
     * @param bool       $locked            a block a previous actor of the step form filled, its
     *                                      sub-blocks included: shown as stored, read only
     */
    public static function displayBlockContent($metademands, $metademands_data, $preview, $block, $line, $subblocks_data, $itilcategories_id, $use_model, bool $locked = false)
    {
        $debug = isset($_SESSION['glpi_use_mode'])
            && $_SESSION['glpi_use_mode'] == Session::DEBUG_MODE;

        $keys = array_keys($line);

        // The frame and the floating block number only show up to a designer. The colour
        // used to be printed as a <style> block once per block; it now travels as the
        // --md-preview-color variable read by .md-preview-tag in css/metademands.css.
        $preview_color = ($preview || $debug) ? Field::setColor($block) : '';

        // Blocks shown as tabs already carry their title in the tab itself, except in
        // the preview where the designer needs to tell them apart.
        $display_blocks_as_tab = 0;
        static $sc_cache = [];
        $meta_id_for_sc = $metademands->getID();
        if (!isset($sc_cache[$meta_id_for_sc])) {
            $sc_obj = new Configstep();
            $sc_obj->getFromDBByCrit(['plugin_metademands_metademands_id' => $meta_id_for_sc]);
            $sc_cache[$meta_id_for_sc] = $sc_obj->fields ?? [];
        }
        if ($metademands->fields['step_by_step_mode'] == 1
            && isset($sc_cache[$meta_id_for_sc]['see_blocks_as_tab'])
            && $sc_cache[$meta_id_for_sc]['see_blocks_as_tab'] == 1) {
            $display_blocks_as_tab = 1;
        }

        // getBlockTitleHtml() enriches $line with the parameters and the custom values of
        // the title field, which the fields loop below reads back.
        $title_html = '';
        if (($display_blocks_as_tab == 0 || $preview)
            && $line[$keys[0]]['type'] == 'title-block') {
            $title_html = self::getBlockTitleHtml($metademands, $metademands_data, $line, $preview, $itilcategories_id);
        }

        ob_start();
        foreach ($line as $key => $data) {
            self::displayBlockFields($metademands, $metademands_data, $preview, $keys, $line, $key, $data, $block, $itilcategories_id, $locked);
        }
        $fields_html = (string) ob_get_clean();

        // A sub-block may open its own sub-blocks: they are rendered right after it, each
        // once even when several fields open it.
        $subblocks_html = [];
        $rendered = [(int) $block => true];
        $pending = self::getSameBlockSubblocks($line, $block);
        while (($subfield = array_shift($pending)) !== null) {
            if (isset($rendered[(int) $subfield])) {
                continue;
            }
            $rendered[(int) $subfield] = true;

            $subs = $subblocks_data[$subfield] ?? [];
            if (count($subs) === 0) {
                // The legacy code closed a wrapper it had not opened when the sub-block held
                // no field, so the row of the whole block was cut short right there.
                continue;
            }

            ob_start();
            foreach ($subs as $k => $sub) {
                self::displayBlockFields(
                    $metademands,
                    $metademands_data,
                    $preview,
                    $keys,
                    $subs,
                    $k,
                    $sub,
                    $block,
                    $itilcategories_id,
                    $locked,
                );
            }
            $subblocks_html[] = ['id' => $subfield, 'html' => (string) ob_get_clean()];

            $pending = array_merge(self::getSameBlockSubblocks($subs, $subfield), $pending);
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/block_content.html.twig', [
            'block' => (int) $block,
            'preview_color' => $preview_color,
            'background_color' => Metademand::toThemedBackground($metademands->fields['background_color'] ?? ''),
            'is_preview' => $preview || $debug,
            'show_model_alert' => ($block == 1 && $use_model == 1),
            'is_form_information' => self::isFormInformationBlock((int) $block, $line),
            'title_html' => $title_html,
            'fields_html' => $fields_html,
            'subblocks' => $subblocks_html,
            'locked' => $locked,
        ]);
    }


    /**
     * The block of the information of the form, before the others: nothing to fill in it.
     *
     * @param int   $block
     * @param array $line  fields of the block
     *
     * @return bool
     */
    public static function isFormInformationBlock(int $block, array $line): bool
    {
        return $block === Forminformation::BLOCK
            && in_array('forminformation', array_column($line, 'type'), true);
    }

    /**
     * Build the title field of a block and enrich its line with the parameters and the
     * custom values the designer attached to it.
     *
     * @param Metademand $metademands
     * @param array      $metademands_data
     * @param array      $line              enriched in place, the fields loop reads it back
     * @param bool       $preview
     * @param int        $itilcategories_id
     *
     * @return string
     */
    private static function getBlockTitleHtml($metademands, $metademands_data, array &$line, $preview, $itilcategories_id): string
    {
        $keys = array_keys($line);
        $data = $line[$keys[0]];
        $tb_field_id = (int) $line[$keys[0]]['id'];

        $fp_tb = FieldParameter::getFromStaticCache($tb_field_id);
        if ($fp_tb === false) {
            $fieldparameter = new FieldParameter();
            $fp_tb = $fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $tb_field_id])
                ? $fieldparameter->fields
                : null;
        }

        if ($fp_tb !== null) {
            $params = $fp_tb;
            unset($params['plugin_metademands_fields_id'], $params['id']);
            $data = array_merge($line[$keys[0]], $params);
            if (isset($fp_tb['default'])) {
                $line[$keys[0]]['default_values'] = FieldParameter::_unserialize($fp_tb['default']);
            }
            if (isset($fp_tb['custom'])) {
                $line[$keys[0]]['custom_values'] = FieldParameter::_unserialize($fp_tb['custom']);
            }
        }

        if (in_array($line[$keys[0]]['type'], FieldCustomvalue::$allowed_customvalues_types)
            || in_array($line[$keys[0]]['item'], FieldCustomvalue::$allowed_customvalues_items)) {
            $fc_tb = FieldCustomvalue::getFromStaticCache($tb_field_id);
            if ($fc_tb === false) {
                $field_custom = new FieldCustomvalue();
                $fc_tb = $field_custom->find(['plugin_metademands_fields_id' => $tb_field_id], 'rank') ?: [];
            }
            if (count($fc_tb) > 0) {
                $line[$keys[0]]['custom_values'] = $fc_tb;
            }
        }

        ob_start();
        Field::displayFieldByType($metademands, $metademands_data, $data, $preview, $itilcategories_id);

        return (string) ob_get_clean();
    }


    /**
     * List the sub-blocks the fields of a block open inside that same block, in the
     * order of the value that triggers them.
     *
     * @param array $line
     * @param int   $block
     *
     * @return array list of sub-block ranks
     */
    private static function getSameBlockSubblocks(array $line, $block): array
    {
        $subblocks = [];
        $check_values = [];

        foreach ($line as $data) {
            $fo_cached = FieldOption::getFromStaticCache((int) $data['id']);
            if ($fo_cached === false) {
                $fieldopt = new FieldOption();
                $fo_cached = $fieldopt->find([
                    'plugin_metademands_fields_id' => $data['id'],
                    'hidden_block_same_block'      => 1,
                ]) ?: [];
            }
            // An option on any value but one applies to each other value
            $fo_cached = FieldOption::expandNegated($fo_cached);

            $has_subblock = false;
            foreach ($fo_cached as $opt) {
                if (($opt['hidden_block_same_block'] ?? 0) != 1) {
                    continue;
                }
                $check_values[$opt['check_value']] = $opt['hidden_block'];
                $has_subblock = true;
            }

            if ($has_subblock) {
                asort($check_values);
                $subblocks[$data['rank']] = $check_values;
            }
        }

        return array_values($subblocks[$block] ?? []);
    }


    /**
     * Render one field of a block: the break it may open towards another block, the
     * field itself, then the scripts its options carry.
     *
     * @param Metademand $metademands
     * @param array      $metademands_data
     * @param bool       $preview
     * @param array      $keys
     * @param array      $line
     * @param int|string $key
     * @param array      $data
     * @param int        $block
     * @param int        $itilcategories_id
     * @param bool       $locked            a field of a block a previous actor of the step form
     *                                      filled: shown as stored (Field::displayFieldByType())
     */
    public static function displayBlockFields($metademands, $metademands_data, $preview, $keys, $line, $key, $data, $block, $itilcategories_id, bool $locked = false)
    {
        $debug = isset($_SESSION['glpi_use_mode'])
            && $_SESSION['glpi_use_mode'] == Session::DEBUG_MODE;

        if ($locked) {
            $data['md_step_locked'] = true;
        }

        $config_url = '';
        if (Session::getCurrentInterface() == 'central' && $preview) {
            $config_url = Toolbox::getItemTypeFormURL(Field::class) . "?id=" . $data['id'];
        }

        $data = self::mergeFieldParameters($data);
        $data = self::mergeFieldCustomValues($data, true);

        // The field belongs to another block than the one being rendered: close the
        // wrappers of the current block and open the ones of the new block.
        $key_indexes = array_flip($keys);
        if (isset($key_indexes[$key])
            && isset($keys[$key_indexes[$key] - 1])
            && $data['rank'] != $line[$keys[$key_indexes[$key] - 1]]['rank']) {
            self::displayBlockBreak($metademands, $data, $preview || $debug, $debug, $block, $config_url);
        }

        if ($data['type'] != 'title-block') {
            // The counter used to drive a column layout whose style was computed after
            // the row had already been printed, so it never reached the markup.
            $count = 0;
            Field::displayFieldByType(
                $metademands,
                $metademands_data,
                $data,
                $preview,
                $itilcategories_id,
                $count,
            );
        }

        // If values are saved in session we retrieve it
        //needed to load twice
        if (isset($_SESSION['plugin_metademands'][$metademands->getID()]['fields'])) {
            foreach ($_SESSION['plugin_metademands'][$metademands->getID()]['fields'] as $id => $value) {
                if (strval($data['id']) === strval($id)) {
                    $data['value'] = $value;
                } elseif ($data['id'] . '-2' === $id) {
                    $data['value-2'] = $value;
                }
            }
        }

        // The urgency, priority and impact fields are kept out of the merge feeding the
        // renderer above, but the option scripts below still read their custom values.
        // The second FieldParameter merge that stood here queried the very same row as
        // mergeFieldParameters() and merged the very same keys, none of which can reach
        // the session values set right above: the table holds no 'value' column.
        $data = self::mergeFieldCustomValues($data, false);

        //verifie si une sous metademande doit etre lancé
        FieldOption::taskScript($data, $itilcategories_id);

        //Active champs obligatoires sur les fields_link
        FieldOption::fieldsMandatoryScript($data, $itilcategories_id);

        //Affiche les hidden_link
        FieldOption::fieldsHiddenScript($data, $itilcategories_id);

        //cache ou affiche les hidden_block & child_blocks
        //not in the preview of the "Wizard creation" tab: every block stays visible there
        if (!$preview) {
            FieldOption::blocksHiddenScript($data, $itilcategories_id);
        }

        FieldOption::checkboxScript($data);

        // Values given by default to other fields
        FieldOption::displayDefaultValueTrigger($data);

        FieldOption::checkConditions($data);
    }


    /**
     * Merge the parameters a designer set on a field into its data.
     *
     * @param array $data
     *
     * @return array
     */
    private static function mergeFieldParameters(array $data): array
    {
        $cached = FieldParameter::getFromStaticCache((int) $data['id']);
        if ($cached === false) {
            // cache not warmed — fall back to single DB query
            $fieldparameter = new FieldParameter();
            $cached = $fieldparameter->getFromDBByCrit(['plugin_metademands_fields_id' => $data['id']])
                ? $fieldparameter->fields
                : null;
        }

        if ($cached === null) {
            return $data;
        }

        $params = $cached;
        unset($params['plugin_metademands_fields_id'], $params['id']);
        $data = array_merge($data, $params);

        if (isset($cached['default'])) {
            $data['default_values'] = FieldParameter::_unserialize($cached['default']);
        }
        if (isset($cached['custom'])) {
            $data['custom_values'] = FieldParameter::_unserialize($cached['custom']);
        }

        return $data;
    }


    /**
     * Merge the values a designer listed for a field into its data.
     *
     * @param array $data
     * @param bool  $skip_itil_levels urgency, priority and impact carry the core value
     *                                lists, the renderer must not see a custom one
     *
     * @return array
     */
    private static function mergeFieldCustomValues(array $data, bool $skip_itil_levels): array
    {
        if (!isset($data['type'])
            || (!in_array($data['type'], FieldCustomvalue::$allowed_customvalues_types)
                && !in_array($data['item'], FieldCustomvalue::$allowed_customvalues_items))) {
            return $data;
        }

        if ($skip_itil_levels
            && in_array($data['item'], ['urgency', 'priority', 'impact'])) {
            return $data;
        }

        $cached = FieldCustomvalue::getFromStaticCache((int) $data['id']);
        if ($cached === false) {
            $field_custom = new FieldCustomvalue();
            $cached = $field_custom->find(['plugin_metademands_fields_id' => $data['id']], 'rank') ?: [];
        }

        if (count($cached) > 0) {
            $data['custom_values'] = $cached;
        }

        return $data;
    }


    /**
     * Close the wrappers of the block being rendered and open the ones of the block the
     * current field belongs to.
     *
     * @param Metademand $metademands
     * @param array      $data
     * @param bool       $is_preview
     * @param bool       $debug
     * @param int        $block
     * @param string     $config_url form of the title field, empty outside the central preview
     */
    private static function displayBlockBreak($metademands, array $data, bool $is_preview, bool $debug, $block, string $config_url): void
    {
        $title = null;

        if ($data['type'] == 'title-block') {
            if (empty($label = Field::displayField($data['id'], 'name'))) {
                $label = $data['name'];
            }

            // The secondary label and the comment are designer-defined rich HTML, sanitized
            // by |safe_html in the template.
            $label2 = '';
            if (!empty($data['label2'])) {
                if (empty($label2 = Field::displayField($data['id'], 'label2'))) {
                    $label2 = $data['label2'];
                }
            }

            $comment = '';
            if (!empty($data['comment'])) {
                if (empty($comment = Field::displayField($data['id'], 'comment'))) {
                    $comment = $data['comment'];
                }
            }

            $title = [
                'color' => Metademand::toThemedForeground(Metademand::getTitleblockColor($data['color'] ?? '')),
                'label' => $label,
                'id' => $data['id'],
                'label2' => (string) $label2,
                'comment' => (string) $comment,
            ];
        }

        TemplateRenderer::getInstance()->display('@metademands/wizard/block_break.html.twig', [
            'block' => (int) $block,
            'is_preview' => $is_preview,
            'debug' => $debug,
            'preview_color' => $is_preview ? Field::setColor($block) : '',
            // The legacy code read this colour from an undefined $meta variable, so the
            // row never got the background the designer had picked.
            'background_color' => Metademand::toThemedBackground($metademands->fields['background_color'] ?? ''),
            'config_url' => $config_url,
            'title' => $title,
        ]);
    }


    /**
     * Hand the wizard configuration to public/scripts/wizard_form.js, which publishes it
     * as window.metademandparams / window.metademandconditionsparams for
     * public/scripts/metademands.js, shows the first tab and wires the navigation.
     *
     * The keys and value types are the ones the legacy inline script produced: the
     * scalars it quoted stay strings, since metademands.js compares them loosely.
     *
     * @param array $metaparams           from getDefaultParams()
     * @param array $metaconditionsparams from getConditionsParams()
     *
     * @return void
     */
    public static function validateScript($metaparams, $metaconditionsparams)
    {
        $params = [
            'useconfirm'             => (string) $metaparams['useconfirm'],
            'confirmmsg'             => $metaparams['confirmmsg'],
            'is_order'               => (string) $metaparams['is_order'],
            'root_doc'               => $metaparams['root_doc'],
            'paramUrl'               => $metaparams['paramUrl'],
            'edit_model'             => (string) $metaparams['edit_model'],
            'seeform'                => (string) $metaparams['seeform'],
            'id'                     => (string) $metaparams['ID'],
            'nameform'               => $metaparams['nameform'],
            'block_id'               => (string) $metaparams['block_id'],
            // The route the server judges the request on (Step::getRoute()): the tab the actor
            // starts at, and those before it, filled by the previous actors and read only
            'step_start_block'       => (int) ($metaparams['step_start_block'] ?? 0),
            'locked_blocks'          => array_map('intval', array_values($metaparams['locked_blocks'] ?? [])),
            'msg'                    => $metaparams['alert'],
            // The msgid carries a literal backslash that the legacy JS string literal
            // swallowed: keep the text the requester used to read.
            'msg_regex'              => str_replace("\\'", "'", $metaparams['alert_regex']),
            'seesummary'             => (string) $metaparams['see_summary'],
            // An object even when empty, like the legacy literal json_encode() produced
            // for a keyed array.
            'json_all_meta_fields'   => (object) $metaparams['json_all_meta_fields'],
            'currentTab'             => 0,
            'use_as_step'            => (string) $metaparams['use_as_step'],
            'listStepBlock'          => array_map('intval', array_values($metaparams['listStepBlocks'])),
            // The legacy code quoted booleans: true became '1' and false ''.
            'havenextuser'           => $metaparams['havenextuser'] ? '1' : '',
            'changestepbystepoption' => $metaparams['changestepbystepoption'] ? '1' : '',
            'updatestepform'         => (string) $metaparams['updatestepform'],
        ];

        $conditions = [
            'root_doc'      => $metaconditionsparams['root_doc'],
            'use_condition' => $metaconditionsparams['use_condition'] ? '1' : '',
            'show_rule'     => (string) $metaconditionsparams['show_rule'],
            'show_button'   => (string) $metaconditionsparams['show_button'],
            'use_richtext'  => (string) $metaconditionsparams['use_richtext'],
            // Still a JSON string: the Fields classes inline it into their own scripts.
            'richtext_ids'  => json_decode($metaconditionsparams['richtext_id'], true) ?? [],
        ];

        TemplateRenderer::getInstance()->display('@metademands/wizard/form_params.html.twig', [
            'params'     => $params,
            'conditions' => $conditions,
        ]);
    }

    /**
     * @param       $metademands_id
     * @param       $values
     * @param array $options
     *
     * @throws \GlpitestSQLError
     */
    public static function createMetademands($metademands_id, $values, $options = [])
    {
        // Second entry point into the same paramUrl sink, with the same PHP 8 string
        // comparison pitfall as front/wizard.form.php:296.
        $current_ticket_id = (int) ($values['fields']['current_ticket_id'] ?? 0);
        if ($current_ticket_id > 0) {
            $options['current_ticket_id'] = $current_ticket_id;
        }
        if (isset($values['fields']['meta_validated'])) {
            $options['meta_validated'] = $values['fields']['meta_validated'];
        }

        $self = new self();
        $metademands = new Metademand();
        // The single way to the creation of the objects (Metademand::addObjects()): never from a form no longer
        // available (#377), whichever request leads here - the "Preview" of its designers included
        $is_available = $metademands->getFromDB($metademands_id) && $metademands->canBeFilled();
        if (!$is_available) {
            Session::addMessageAfterRedirect(__('This form is not available', 'metademands'), false, ERROR);
        }
        // Step by step, the request is created by its last actor only, with the values its actors stored
        // for the blocks before his (Step::prepareCreation()): whichever request leads here, the step
        // create_metademands being reached by a GET with what the session holds
        $creation = $is_available ? Step::prepareCreation($metademands, is_array($values) ? $values : []) : null;
        if ($creation !== null && !$creation['allowed']) {
            Session::addMessageAfterRedirect($creation['message'], false, ERROR);
            unset($_SESSION['plugin_metademands'][$metademands_id]);
        }
        if ($creation !== null && $creation['allowed']) {
            $values = $creation['values'];
            if ($creation['step_by_step']) {
                // The objects read in session what the fields render outside field[]: the quantities of the
                // baskets, those stored for a locked one (Step::prepareCreation()); the lines of the free
                // tables, never stored with a step form, none for a locked one
                if (array_key_exists('quantities', $values)) {
                    $_SESSION['plugin_metademands'][$metademands_id]['quantities'] = $values['quantities'];
                }
                foreach ($creation['locked_fields'] as $locked_id) {
                    unset(
                        $_SESSION['plugin_metademands'][$metademands_id]['freetables'][$locked_id],
                        $values['freetables'][$locked_id],
                    );
                }
            }
            // Set whatever the caller passed: the fields kept as their actors stored them, the step form
            // verified (deleted once the objects are created) and its requesters
            $options['step_locked_fields']              = $creation['locked_fields'];
            $options['plugin_metademands_stepforms_id'] = $creation['stepform'] !== null ? (int) $creation['stepform']->getID() : 0;
            $options['step_requesters']                 = $creation['requesters'];

            if ($metademands->fields['is_order'] == 1
                && isset($values['basket'])) {
                $basketclass = new Basketline();
                $current_user = Session::getLoginUserID();

                // Preload all upload basket lines for this user/metademand in one query
                // Indexed as $upload_index[field_id][line] = row
                $upload_index = [];
                foreach ($basketclass->find([
                    'plugin_metademands_metademands_id' => $metademands_id,
                    'users_id' => $current_user,
                    'name' => 'upload',
                ]) as $row) {
                    $upload_index[(int) $row['plugin_metademands_fields_id']][(int) $row['line']] = $row;
                }

                if ($metademands->fields['create_one_ticket'] == 0) {
                    //create one ticket for each basket
                    foreach ($values['basket'] as $k => $basket) {
                        $datas = [];
                        $datas['basket'] = $basket;

                        unset(
                            $values['fields']['_filename'],
                            $values['fields']['_prefix_filename'],
                            $values['fields']['_tag_filename'],
                        );
                        $filename = [];
                        $prefixname = [];
                        $tagname = [];
                        $line = $k + 1;
                        foreach ($basket as $key => $val) {
                            if (isset($upload_index[(int) $key][$line]) && !empty($val)) {
                                $files = json_decode($val, true);
                                foreach ($files as $file) {
                                    $filename[]    = $file['_filename'];
                                    $prefixname[]  = $file['_prefix_filename'];
                                    $tagname[]     = $file['_tag_filename'];
                                }
                            }
                        }

                        $values['fields']['_filename'] = $filename;
                        $values['fields']['_prefix_filename'] = $prefixname;
                        $values['fields']['_tag_filename'] = $tagname;

                        $datas['fields'] = $values['fields'];

                        $result = Metademand::addObjects($metademands_id, $datas, $options);
                        if (is_array($result)) {
                            Session::addMessageAfterRedirect($result['message']);
                        }
                    }
                    $basketclass->deleteByCriteria([
                        'plugin_metademands_metademands_id' => $metademands_id,
                        'users_id' => $current_user,
                    ]);
                } else {
                    //create one ticket for all basket
                    unset(
                        $values['fields']['_filename'],
                        $values['fields']['_prefix_filename'],
                        $values['fields']['_tag_filename'],
                    );
                    $filename = [];
                    $prefixname = [];
                    $tagname = [];
                    foreach ($values['basket'] as $k => $basket) {
                        $line = $k + 1;
                        foreach ($basket as $key => $val) {
                            if (isset($upload_index[(int) $key][$line]) && !empty($val)) {
                                $files = json_decode($val, true);
                                foreach ($files as $file) {
                                    $filename[]    = $file['_filename'];
                                    $prefixname[]  = $file['_prefix_filename'];
                                    $tagname[]     = $file['_tag_filename'];
                                }
                            }
                        }
                    }
                    $values['fields']['_filename'] = $filename;
                    $values['fields']['_prefix_filename'] = $prefixname;
                    $values['fields']['_tag_filename'] = $tagname;

                    $basketclass->deleteByCriteria([
                        'plugin_metademands_metademands_id' => $metademands_id,
                        'users_id' => $current_user,
                    ]);

                    $result = Metademand::addObjects($metademands_id, $values, $options);
                    if (is_array($result)) {
                        Session::addMessageAfterRedirect($result['message']);
                    }
                }
            } else {
                //not in basket: the step form goes once the objects are created (Metademand::addObjects())
                $result = Metademand::addObjects($metademands_id, $values, $options);

                if (is_array($result)) {
                    Session::addMessageAfterRedirect($result['message']);
                }
            }
        }
        unset($_SESSION['plugin_metademands']);

        if (!empty($options['resources_id'])) {
            Html::redirect(PLUGIN_RESOURCES_WEBDIR . "/front/wizard.form.php");
        } elseif (isset($options['collect_metademands']) && $options['collect_metademands'] == true) {
            return true;
        } else {
            if (Plugin::isPluginActive('servicecatalog')
                && Session::haveRight(Profile::RIGHT_SERVICECATALOG, READ)) {
                if (method_exists(ServiceCatalogConfig::class, 'getMultiEntityRedirection') && ServiceCatalogConfig::getConfig()->getMultiEntityRedirection()) {
                    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php?changeactiveentity");
                } elseif (method_exists(ServiceCatalogConfig::class, 'getTicketRedirection') && ServiceCatalogConfig::getConfig()->getTicketRedirection() && isset($result) && isset($result['id']) && $result['id'] > 0) {
                    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/ticket.form.php?id=" . $result['id']);
                } elseif (Session::haveRight(Profile::RIGHT_SERVICECATALOG_REDIRECT_ON_MENU, READ)) {
                    Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
                } else {
                    $type = $metademands->fields['type'];
                    if ($type > 0) {
                        Html::back();
                        //                        Html::redirect(
                        //                            PLUGIN_SERVICECATALOG_WEBDIR . "/front/choosecategory.form.php?type=$type&level=1"
                        //                        );
                    } else {
                        Html::redirect(PLUGIN_SERVICECATALOG_WEBDIR . "/front/main.form.php");
                    }
                }
            } elseif (Session::haveRight(Metademand::$rightname, READ)) {
                if (Plugin::isPluginActive('servicecatalog') && method_exists(ServiceCatalogConfig::class, 'getTicketRedirection') && ServiceCatalogConfig::getConfig()->getTicketRedirection() && isset($result) && isset($result['id']) && $result['id'] > 0) {
                    // Absolute URL of the core form: root_doc . "front/..." lacked the slash, a
                    // relative URL the browser resolved from the plugin page that posted the
                    // form (/plugins/metademands/front/front/ticket.form.php)
                    Html::redirect(\Ticket::getFormURLWithID((int) $result['id']));
                } else {
                    Html::redirect($self->getFormURL() . "?step=" . Metademand::STEP_INIT);
                }
            } else {
                Html::back();
            }
        }
    }

    /**
     * @param      $message
     * @param bool $error
     *
     * @return string
     */
    public static function showMessage($message, $error = false)
    {
        return TemplateRenderer::getInstance()->render('@metademands/wizard/message.html.twig', [
            'message'  => $message,
            'is_error' => (bool) $error,
        ]);
    }

    /**
     * @param       $value
     * @param       $id
     * @param       $post
     * @param       $fieldname
     * @param false $on_order
     *
     * @return array
     */
    public static function checkvalues($value, $id, $post, $fieldname, $on_order = false)
    {
        $KO = false;
        $content = [];

        $field = new Field();
        if ($field->getFromDB($value["id"])) {
            // Not in the wizard: nothing to check nor to keep
            if ((int) ($field->fields['is_active'] ?? 1) === 0) {
                return ['result' => false, 'content' => []];
            }
            $value = Field::getAllParamsFromField($field);
        }

        if (($value['type'] == 'date_interval' || $value['type'] == 'datetime_interval') && !isset($value['second_date_ok'])) {
            $value['second_date_ok'] = true;
        }

        if (!isset($post[$fieldname][$id])) {
            $post[$fieldname][$id] = "";
        }

        //        $content[$id]['plugin_metademands_fields_id'] = $id;
        //        $content[$id]['value'] = (isset($post[$fieldname][$id])) ? $post[$fieldname][$id] : "";
        //        $content[$id]['value2'] = (isset($post[$fieldname][$id . "-2"])) ? $post[$fieldname][$id . "-2"] : "";
        //        $content[$id]['item'] = $value['item'];
        //        $content[$id]['type'] = $value['type'];
        //
        //        return ['result' => $KO, 'content' => $content];


        if ($value['is_mandatory'] == 1
            && $value['type'] != 'title'
            && $value['type'] != 'title-block'
            && $value['type'] != 'informations'
            && $value['type'] != 'forminformation'
            && $value['type'] != 'contractinformation'
            && $value['type'] != 'checkbox'
            && $value['type'] != 'radio'
            && $value['item'] != 'ITILCategory_Metademands'
            && $value['type'] != 'upload'
            && $value['type'] != 'freetable'
            && $value['type'] != 'dropdown_multiple') {
            if (!self::checkMandatoryFields(
                $fieldname,
                $value,
                [
                    'id' => $id,
                    'value' => $post[$fieldname][$id],
                ],
                $post,
            )) {
                $KO = true;
            } else {
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
                if (isset($post[$fieldname][$id . "-2"])
                    && ($value['type'] == 'date_interval' || $value['type'] == 'datetime_interval')
                    && $value['second_date_ok']) {
                    $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id . "-2"] = $post[$fieldname][$id . "-2"];
                }
            }
        } elseif ($value['is_mandatory'] == 1
            && $value['item'] == 'ITILCategory_Metademands') {
            if (!self::checkMandatoryFields(
                $fieldname,
                $value,
                [
                    'id' => $id,
                    'value' => $post[$fieldname][$id],
                ],
                $post,
            )) {
                $KO = true;
            } else {
                $content[$id]['plugin_metademands_fields_id'] = $id;
                if ($on_order == false) {
                    $content[$id]['value'] = $post['field_plugin_servicecatalog_itilcategories_id'] ?? 0;
                } else {
                    $content[$id]['value'] = $post['basket_plugin_servicecatalog_itilcategories_id'] ?? 0;
                }

                $content[$id]['value2'] = "";
                $content[$id]['item'] = $value['item'];
                $content[$id]['type'] = $value['type'];
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
            }
        } elseif ($value['is_mandatory'] == 1
            && $value['type'] == 'checkbox') {
            if (!self::checkMandatoryFields(
                $fieldname,
                $value,
                ['id' => $id, 'value' => $post[$fieldname][$id]],
                $post,
            )) {
                $KO = true;
            } else {
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
            }
        } elseif ($value['is_mandatory'] == 1
            && $value['type'] == 'radio') {
            if (!self::checkMandatoryFields(
                $fieldname,
                $value,
                ['id' => $id, 'value' => $post[$fieldname][$id]],
                $post,
            )) {
                $KO = true;
            } else {
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
            }
        } elseif ($value['is_mandatory'] == 1
            && $value['type'] == 'upload') {
            if ($value['is_basket'] == 1
                && isset($post[$fieldname][$id]) && !empty($post[$fieldname][$id])) {
                $files = json_decode($post[$fieldname][$id], 1);
                foreach ($files as $file) {
                    $post['_filename'][] = $file['_filename'];
                    $post['_prefix_filename'][] = $file['_prefix_filename'];
                    $post['_tag_filename'][] = $file['_tag_filename'];
                }
            }
            if (!self::checkMandatoryFields($fieldname, $value, ['id' => $id, 'value' => 1], $post)) {
                $KO = true;
            } else {
                //not in basket mode
                //                if (isset($post['_filename'])) {
                //                    foreach ($post['_filename'] as $key => $filename) {
                //                        $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields']['files']['_prefix_filename'][] = $post['_prefix_filename'][$key];
                //                        $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields']['files']['_tag_filename'][] = $post['_tag_filename'][$key];
                //                        $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields']['files']['_filename'][] = $post['_filename'][$key];
                //                    }
                //                }
            }
        } elseif ($value['is_mandatory'] == 1
            && $value['type'] == 'dropdown_multiple') {
            if (!isset($post[$fieldname][$id])) {
                if (!self::checkMandatoryFields(
                    $fieldname,
                    $value,
                    [
                        'id' => $id,
                        'value' => [],
                    ],
                    $post,
                )) {
                    $KO = true;
                    $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = [];
                } else {
                    $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = [];
                }
            } else {
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
            }
        } elseif (in_array($value['type'], ['text', 'tel'], true)
            && !empty($value['regex'])
            && is_string($post[$fieldname][$id])
            && $post[$fieldname][$id] !== '') {
            // An optional answer given must have the format of the regex too: only the mandatory
            // fields were checked, the regex of the others was left to the browser
            if (!self::checkMandatoryFields(
                $fieldname,
                $value,
                [
                    'id' => $id,
                    'value' => $post[$fieldname][$id],
                ],
                $post,
            )) {
                $KO = true;
            } else {
                $_SESSION['plugin_metademands'][$post['form_metademands_id']]['fields'][$id] = $post[$fieldname][$id];
            }
        }
        // An optional interval given must be ordered too: only the mandatory fields were checked
        if ($value['is_mandatory'] != 1
            && $KO === false
            && ($value['type'] == 'date_interval' || $value['type'] == 'datetime_interval')
            && !self::checkMandatoryFields(
                $fieldname,
                $value,
                [
                    'id' => $id,
                    'value' => $post[$fieldname][$id] ?? '',
                ],
                $post,
            )) {
            $KO = true;
        }

        // A date compared with another date field of the form
        if ($KO === false
            && in_array($value['type'], Date::COMPARABLE_TYPES, true)
            && !self::checkDateCompare($value, $id, $post, $fieldname)) {
            $KO = true;
        }

        //INFO : not used for update basket
        if ($value['item'] != 'ITILCategory_Metademands'
            && $KO === false
            && isset($post[$fieldname][$id])) {
            $content[$id]['plugin_metademands_fields_id'] = $id;
            if ($value['type'] != "upload") {
                if ($value['type'] == "freetable") {
                    $content[$id]['value'] = (is_array(
                        $post[$fieldname][$id],
                    )) ? FieldParameter::_serializeArray(
                        $post[$fieldname][$id],
                    ) : $post[$fieldname][$id];
                } else {
                    if (is_array($post[$fieldname][$id])) {
                        $content[$id]['value'] = FieldParameter::_serializeArray($post[$fieldname][$id]);
                    } else {
                        $content[$id]['value'] = $post[$fieldname][$id];
                    }

                }
            }
            $content[$id]['value2'] = (isset($post[$fieldname][$id . "-2"])) ? $post[$fieldname][$id . "-2"] : "";
            $content[$id]['item'] = $value['item'];
            $content[$id]['type'] = $value['type'];

            if (isset($post['_filename']) && $value['type'] == "upload") {
                $files = [];
                foreach ($post['_filename'] as $key => $filename) {
                    $files[$key]['_prefix_filename'] = $post['_prefix_filename'][$key];
                    $files[$key]['_tag_filename'] = $post['_tag_filename'][$key];
                    $files[$key]['_filename'] = $post['_filename'][$key];
                }
                $content[$id]['value'] = json_encode($files);
            }
        }

        return ['result' => $KO, 'content' => $content];
    }

    /**
     * Comparison of a date field with another date field of the form (Fields\Date): the
     * reference date is posted with it, or kept in session from a previous step.
     *
     * @param array  $value     field definition
     * @param mixed  $id        field id
     * @param array  $post      posted values
     * @param string $fieldname key of the posted values
     *
     * @return bool false, with a message, when the date does not respect the comparison
     */
    private static function checkDateCompare(array $value, $id, array $post, $fieldname): bool
    {
        $reference_id = (int) ($value['date_compare_fields_id'] ?? 0);
        if ($reference_id <= 0) {
            return true;
        }
        $metademands_id = (int) ($post['form_metademands_id'] ?? $post['metademands_id'] ?? 0);
        $date           = $post[$fieldname][$id] ?? '';
        $reference_date = $post[$fieldname][$reference_id]
            ?? $_SESSION['plugin_metademands'][$metademands_id]['fields'][$reference_id]
            ?? '';

        $reference = new Field();
        if (!$reference->getFromDB($reference_id)
            || (int) $reference->fields['plugin_metademands_metademands_id'] !== (int) ($value['plugin_metademands_metademands_id'] ?? 0)
            || !in_array($reference->fields['type'], Date::COMPARABLE_TYPES, true)) {
            return true;
        }
        // A date of a hidden block is not part of the answer
        $hidden_blocks = $_SESSION['plugin_metademands'][$metademands_id]['hidden_blocks'] ?? [];
        if (in_array($reference->fields['rank'], $hidden_blocks)
            || in_array($value['rank'] ?? null, $hidden_blocks)) {
            return true;
        }

        $operator = (string) ($value['date_compare_operator'] ?? Date::DEFAULT_COMPARE_OPERATOR);
        if (Date::isCompareOk($date, $reference_date, $operator)) {
            return true;
        }

        $reference_label = Field::displayField($reference_id, 'name');
        if ($reference_label === '') {
            $reference_label = (string) $reference->fields['name'];
        }
        $label = Field::displayField($id, 'name');
        if ($label === '') {
            $label = (string) $value['name'];
        }
        Session::addMessageAfterRedirect(
            Date::getCompareMessage($operator, $label, $reference_label),
            false,
            ERROR,
        );

        return false;
    }

    /**
     * Label of the end date of an interval field, cited by its error messages.
     *
     * @param array $value field definition
     *
     * @return string the second label (stored as HTML), the field name without it
     */
    private static function getEndDateLabel(array $value): string
    {
        $label2 = trim(RichText::getTextFromHtml((string) ($value['label2'] ?? '')));

        return $label2 !== '' ? $label2 : (string) $value['name'];
    }

    /**
     * Order of the two dates of a date or date & hour interval.
     *
     * @param mixed $start start date posted
     * @param mixed $end   end date posted
     *
     * @return bool false only when both dates are given and the end one is earlier than the start one
     */
    public static function isDateIntervalOrdered($start, $end): bool
    {
        if (!is_string($start) || !is_string($end)
            || in_array($start, ['', 'NULL'], true) || in_array($end, ['', 'NULL'], true)) {
            return true;
        }
        $start_time = strtotime($start);
        $end_time   = strtotime($end);

        return $start_time === false || $end_time === false || $end_time >= $start_time;
    }

    /**
     * @param array $value
     * @param array $fields
     * @param       $fieldname
     * @param array $post
     *
     * @return bool
     */
    public static function checkMandatoryFields($fieldname, $value = [], $fields = [], $post = [])
    {
        //Don't check hidden fields of hidden blocks
        if (isset($post["form_metademands_id"])) {
            $post["metademands_id"] = $post["form_metademands_id"];
        }
        $hidden_blocks = $_SESSION['plugin_metademands'][$post["metademands_id"]]['hidden_blocks'] ?? [];
        $dbu = new DbUtils();

        foreach ($hidden_blocks as $hidden_block) {
            $crit["rank"] = $hidden_block;
            $crit["plugin_metademands_metademands_id"] = $post["metademands_id"];
            $meta_fields = $dbu->getAllDataFromTable("glpi_plugin_metademands_fields", $crit);
            $hiddenfields = [];
            foreach ($meta_fields as $meta_field) {
                $hiddenfields[] = $meta_field['id'];
            }
            if (is_array($hiddenfields) && in_array($fields['id'], $hiddenfields)) {
                return true;
            }
        }

        //TODO To Translate ?
        $checkKo = [];
        $checkKoDateInterval = [];
        $checkNbDoc = [];
        $checkRegex = [];
        $msg = [];
        $msg2 = [];
        $msg3 = [];
        $msg4 = [];
        $all_fields = $post[$fieldname];

        if ($value['type'] != 'parent_field') {
            // Check fields empty

            $class = Field::getClassFromType($value['type']);

            switch ($value['type']) {
                case 'title':
                case 'title-block':
                case 'informations':
                case 'forminformation':
                case 'contractinformation':
                case 'link':
                case 'basket':
                    break;
                case 'datetime_interval':
                case 'date_interval':
                case 'datetime':
                case 'time':
                case 'date':
                case 'freetable':
                case 'range':
                case 'number':
                case 'radio':
                case 'dropdown_multiple':
                case 'dropdown':
                case 'dropdown_meta':
                case 'textarea':
                case 'url':
                case 'email':
                case 'tel':
                case 'text':
                    $result = $class::checkMandatoryFields($value, $fields);
                    if ($result['checkKo'] == 1) {
                        $checkKo[] = $result['checkKo'];
                        $msg[] = $result['msg'];
                    }
                    break;
                case 'yesno':
                case 'checkbox':
                case 'dropdown_object':
                case 'dropdown_ldap':
                    $result = $class::checkMandatoryFields($value, $fields);
                    $checkKo[] = $result['checkKo'];
                    $msg[] = $result['msg'];
                    break;
                case 'upload':
                    $result = $class::checkMandatoryFields($value, $post);
                    if ($result['checkKo'] == 1) {
                        $checkKo[] = $result['checkKo'];
                        $msg[] = $result['msg'];
                    }
                    break;
                default:
                    break;
            }

            // Check linked field mandatory
            if (!empty($value['fields_link'])
                && !empty($value['check_value'])
                && Ticket_Field::isCheckValueOK(
                    $fields['value'],
                    $value['check_value'],
                    $value['type'],
                )
                && (empty($all_fields[$value['fields_link']]) || $all_fields[$value['fields_link']] == 'NULL')
            ) {
                $field = new Field();
                $fields_links = $value['fields_link'];

                if (is_array($fields_links)) {
                    foreach ($fields_links as $k => $fields_link) {
                        if ($fields_link > 0) {
                            if ($field->getFromDB($fields_link)) {
                                $msg[] = $field->fields['name'] . ' ' . $field->fields['label2'];
                                $checkKo[] = 1;
                            }
                        }
                    }
                }
            }

            // Check date
            if ($value['type'] == "date"
                || $value['type'] == "datetime"
                || $value['type'] == "date_interval"
                || $value['type'] == "datetime_interval") {
                // date not < today
                if ($fields['value'] != 'NULL'
                    && !empty($fields['value'])
                    && $value['use_future_date'] == 1
                    && !(strtotime($fields['value']) >= strtotime(date('Y-m-d')))) {
                    $msg[] = sprintf(__("Date %s cannot be less than today's date", 'metademands'), $value['name']);
                    $checkKo[] = 1;
                }
            }

            // Check date interval is right: the end date cannot be earlier than the start date
            if (($value['type'] == 'date_interval' || $value['type'] == 'datetime_interval')
                && !self::isDateIntervalOrdered($fields['value'] ?? '', $all_fields[$fields['id'] . '-2'] ?? '')) {
                $msg4[] = sprintf(__("Date %s cannot be less than initial date", 'metademands'), self::getEndDateLabel($value));
                $checkKoDateInterval[] = 1;
            }
            // A mandatory interval needs its end date too, the browser only requires it
            if ($value['is_mandatory'] == 1
                && ($value['type'] == 'date_interval' || $value['type'] == 'datetime_interval')
                && !empty($fields['value']) && $fields['value'] !== 'NULL'
                && in_array($all_fields[$fields['id'] . '-2'] ?? '', ['', 'NULL'], true)) {
                $msg[] = self::getEndDateLabel($value);
                $checkKo[] = 1;
            }

            // Check File upload field
            if ($value['type'] == "upload"
                && !empty($value["max_upload"])
                && isset($post['_filename'])) {
                if ($value["max_upload"] < count($post['_filename'])) {
                    $msg2[] = $value['name'];
                    $checkNbDoc[] = 1;
                }
            }

            // Check text and phone with regex: on the whole answer, as the browser does (pattern)
            if (in_array($value['type'], ['text', 'tel'], true)
                && !empty($value["regex"])) {
                if ((!empty($fields['value']) && $value['is_mandatory'] == 0) || $value['is_mandatory'] == 1) {
                    if (!FieldParameter::matchesRegex((string) $value['regex'], (string) ($fields['value'] ?? ''))) {
                        $example = trim((string) ($value['regex_example'] ?? ''));
                        $msg3[] = ($example !== ''
                            ? sprintf(__('%1$s (expected format: %2$s)', 'metademands'), $value['name'], $example)
                            : $value['name']);
                        $checkRegex[] = 1;
                    }
                }
            }
        }

        if (in_array(1, $checkKo)) {
            Session::addMessageAfterRedirect(
                sprintf(__("Mandatory fields are not filled. Please correct: %s"), implode(', ', $msg)),
                false,
                ERROR,
            );
            return false;
        }
        if (in_array(1, $checkKoDateInterval)) {
            Session::addMessageAfterRedirect(implode(', ', $msg4), false, ERROR);
            return false;
        }
        if (in_array(1, $checkNbDoc)) {
            Session::addMessageAfterRedirect(
                sprintf(
                    __("Too much documents are upload, max %s. Please correct: %s", "metademands"),
                    $value["max_upload"],
                    implode(', ', $msg2),
                ),
                false,
                ERROR,
            );
            return false;
        }
        if (in_array(1, $checkRegex)) {
            Session::addMessageAfterRedirect(
                sprintf(
                    __("Field do not correspond to the expected format. Please correct: %s", "metademands"),
                    implode(', ', $msg3),
                ),
                false,
                ERROR,
            );
            return false;
        }

        return true;
    }


    /**
     * Used for check if hide child metademands
     *
     * @param $check_value
     * @param $plugin_metademands_tasks_id
     * @param $metademandtasks_tasks_id
     * @param $id
     * @param $value
     */
    //    public function checkValueOk($check_value, $plugin_metademands_tasks_id, $metademandtasks_tasks_id, $id, $value, $post)
    //    {
    //        if (isset($post[$id])
    //            && $check_value != null
    //            && in_array($plugin_metademands_tasks_id, $metademandtasks_tasks_id)) {
    //
    //            if (!Ticket_Field::isCheckValueOK($post[$id], $check_value, $value['type'])) {
    //
    //                $metademandToHide = array_keys($metademandtasks_tasks_id, $plugin_metademands_tasks_id);
    //                $_SESSION['metademands_hide'][$metademandToHide[0]] = $metademandToHide[0];
    //                unset($_SESSION['son_meta'][$metademandToHide[0]]);
    //            }
    //        }
    //    }


    //* Function to convert Hex colors to RGBA
    public static function hex2rgba($color, $opacity = false)
    {
        $defaultColor = 'rgb(0,0,0)';

        // Return default color if no color provided
        if (empty($color)) {
            return $defaultColor;
        }

        // Ignore "#" if provided
        if ($color[0] == '#') {
            $color = substr($color, 1);
        }

        // Check if color has 6 or 3 characters, get values
        if (strlen($color) == 6) {
            $hex = [$color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5]];
        } elseif (strlen($color) == 3) {
            $hex = [$color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2]];
        } else {
            return $defaultColor;
        }

        // Convert hex values to rgb values
        $rgb = array_map('hexdec', $hex);

        // Check if opacity is set(rgba or rgb)
        if ($opacity) {
            if (abs($opacity) > 1) {
                $opacity = 1.0;
            }
            $output = 'rgba(' . implode(",", $rgb) . ',' . $opacity . ')';
        } else {
            $output = 'rgb(' . implode(",", $rgb) . ')';
        }

        // Return rgb(a) color string
        return $output;
    }

    public static function createPluginNewKindOfCategory($plug)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'getNewKindOfCategory'])) {
                    return $item->getNewKindOfCategory();
                }
            }
        }
        return false;
    }
}
