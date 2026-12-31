<?php
/**
 * HDCompta — Contrôleur d'onglet Back-Office (Commandes -> Extractions comptables).
 * Compatible PrestaShop 1.7.7 à 9.x.x (charge CSS directement & gère les exports avant rendu layout).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminHdComptaController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
        $this->meta_title = 'HDCompta — Extractions Comptables & TVA';
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        if ($this->module) {
            $this->addCSS(_MODULE_DIR_ . $this->module->name . '/views/css/admin.css');
        }
    }

    public function postProcess()
    {
        if ($this->module && method_exists($this->module, 'maybeHandleDirectExport')) {
            $this->module->maybeHandleDirectExport();
        }
        return parent::postProcess();
    }

    public function initContent()
    {
        parent::initContent();

        /** @var HDCompta $module */
        $module = $this->module;
        $baseUrl = $this->context->link->getAdminLink('AdminHdCompta', true);
        $this->content = $module->renderAdminPanel($baseUrl);

        $this->context->smarty->assign(array(
            'content' => $this->content,
        ));
    }
}
