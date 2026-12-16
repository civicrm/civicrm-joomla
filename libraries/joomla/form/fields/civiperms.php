<?php

defined('JPATH_PLATFORM') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

class JFormFieldCiviperms extends \Joomla\CMS\Form\Field\RulesField {

  /**
   * @var CRM_Core_Config
   */
  private static $civiConfig;

  public function __construct($form = null) {
    $this->bootstrapCivi();
    parent::__construct($form);
  }

  /**
   * TODO: This seems like it should go somewhere more general.
   */
  protected function bootstrapCivi() {
    if (!defined('CIVICRM_SETTINGS_PATH')) {
      define('CIVICRM_SETTINGS_PATH', JPATH_SITE . '/' . 'administrator/components/com_civicrm/civicrm.settings.php');
    }
    if (!defined('CIVICRM_CORE_PATH')) {
      define('CIVICRM_CORE_PATH', JPATH_SITE . '/' . 'administrator/components/com_civicrm/civicrm');
    }
    require_once CIVICRM_SETTINGS_PATH;
    require_once CIVICRM_CORE_PATH . '/CRM/Core/Config.php';
    self::$civiConfig = CRM_Core_Config::singleton();
  }

  /**
   * Overrides parent to allow fetching of extension permissions via custom
   * method JFormFieldCiviperms::getCiviperms().
   *
   * This method was copied from Joomla's /libraries/src/Form/Field/RulesField.php.
   * One line of code was changed to allow extension-declared permissions to be
   * displayed on the screen for managing Joomla permissions/ACLs. Search for
   * CRM-12059 to find the changed line.
   *
   * Future developers: If you change anything else in this method, please note
   * the issue ID in this comment and reference it in the code as well.
   */
  protected function getInput() {
    // Initialise some field attributes.
    $section = $this->section;
    $assetField = $this->assetField;
    $component = empty($this->component) ? 'root.1' : $this->component;
    // Current view is global config?
    $isGlobalConfig = $component === 'root.1';
    // CRM-12059: Get the list of permissions for CiviCRM core and extensions.
    $actions = self::getCiviperms($component, $section, $this->element->children());
    // Get the asset id.
    // Note that for global configuration, com_config injects asset_id = 1 into the form.
    $assetId = $this->form->getValue($assetField);
    $newItem = empty($assetId) && $isGlobalConfig === false && $section !== 'component';
    $parentAssetId = null;
    // If the asset id is empty (component or new item).
    if (empty($assetId)) {
      // Get the component asset id as fallback.
      if (version_compare(JVERSION, '5.0.0', 'lt')) {
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
      }
      else {
        $db = $this->getDatabase();
      }
      $query = $db->getQuery(true)
          ->select($db->quoteName('id'))
          ->from($db->quoteName('#__assets'))
          ->where($db->quoteName('name') . ' = ' . $db->quote($component));
      $db->setQuery($query);
      $assetId = (int) $db->loadResult();
      /**
       * @to do: incorrect info
       * When creating a new item (not saving) it uses the calculated permissions from the component (item <-> component <-> global config).
       * But if we have a section too (item <-> section(s) <-> component <-> global config) this is not correct.
       * Also, currently it uses the component permission, but should use the calculated permissions for achild of the component/section.
       */
    }
    // If not in global config we need the parent_id asset to calculate permissions.
    if (!$isGlobalConfig) {
      // In this case we need to get the component rules too.
      if (version_compare(JVERSION, '5.0.0', 'lt')) {
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
      }
      else {
        $db = $this->getDatabase();
      }
      $query = $db->getQuery(true)
          ->select($db->quoteName('parent_id'))
          ->from($db->quoteName('#__assets'))
          ->where($db->quoteName('id') . ' = ' . $assetId);
      $db->setQuery($query);
      $parentAssetId = (int) $db->loadResult();
    }
    // Get the rules for just this asset (non-recursive).
    $assetRules = Access::getAssetRules($assetId, false, false);
    // Get the available user groups.
    $groups = $this->getUserGroups();

    $extraData = [
      'groups',
      'section',
      'actions',
      'assetId',
      'newItem',
      'assetRules',
      'isGlobalConfig',
      'parentAssetId',
      'component',
    ];
    foreach ($extraData as $data) {
      $this->$data = $$data;
    }
    // Trim the trailing line in the layout file
    return trim($this->getRenderer($this->layout)->render($this->getLayoutData()));
  }

  /**
   * Wrapper around Access::getActionsFromFile() in Joomla 4 / Access::getActions in Joomla 3 to retrieve CiviCRM extension as well
   * as core permissions.
   *
   * @param type $component
   *   @see Access::getActions()
   * @param type $section
   *   @see Access::getActions()
   */
  private static function getCiviperms($component, $section, $elements) {
    $actions = Access::getActionsFromFile(JPATH_ADMINISTRATOR . "/components/{$component}/access.xml", "/access/section[@name='{$section}']/");

    $extPerms = self::$civiConfig->userPermissionClass->getAllModulePermissions(TRUE);
    foreach ($extPerms as $key => $perm) {
      $translation = self::$civiConfig->userPermissionClass->translateJoomlaPermission($key);
      $actions[] = (object) [
        'name' => $translation[0],
        'title' => $perm['label'],
        'description' => $perm['description'],
      ];
    }

    // Iterate over the children and add to the actions.
    foreach ($elements as $el) {
      if ($el->getName() == 'action') {
        $actions[] = (object) [
          'name' => (string) $el['name'],
          'title' => (string) $el['title'],
          'description' => (string) $el['description'],
        ];
      }
    }

    return $actions;
  }

}
