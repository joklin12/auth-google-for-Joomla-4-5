<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.auth_google_jokovlog
 * @author      Jokovlog | Joko Supriyanto | Universitas Siber Muhammadiyah
 * @copyright   Copyright (C) 2025 Jokovlog. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
 defined('JPATH_BASE') or die;
 use Joomla\CMS\Form\FormField;
 use Joomla\CMS\Uri\Uri;
 use Joomla\CMS\Factory;

/**
 * Custom form field to display the Administrator Google Redirect URI.
 */
class JFormFieldAdminredirecturi extends FormField
{
    /**
     * The form field type.
     *
     * @var  string
     */
    protected $type = 'Adminredirecturi';

    /**
     * Method to get the input for the field.
     *
     * @return  string  The field input HTML.
     */
    protected function getInput()
    {
        // Add the copy-to-clipboard javascript function to the document head
        // The static variable ensures it's only added once per page load
        static $scriptAdded = false;
        if (!$scriptAdded) {
            $script = "
            function copyUriToClipboard(inputId, buttonEl) {
                const input = document.getElementById(inputId);
                if (input && navigator.clipboard) {
                    navigator.clipboard.writeText(input.value).then(() => {
                        const originalText = buttonEl.innerHTML;
                        buttonEl.innerHTML = 'Copied!';
                        setTimeout(() => {
                            buttonEl.innerHTML = originalText;
                        }, 2000);
                    }).catch(err => {
                        alert('Failed to copy URL.');
                        console.error('Failed to copy: ', err);
                    });
                }
            }";
            Factory::getDocument()->addScriptDeclaration($script);
            $scriptAdded = true;
        }

        // Generate the Administrator Redirect URI
        $uri = rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';

        // Create the input field with a copy button using Bootstrap's input-group
        $html = '<div class="input-group">';
        $html .= '  <input type="text" class="form-control" id="' . $this->id . '" name="' . $this->name . '" value="' . htmlspecialchars($uri, ENT_COMPAT, 'UTF-8') . '" readonly>';
        $html .= '  <button type="button" class="btn btn-secondary" onclick="copyUriToClipboard(\'' . $this->id . '\', this);" title="Copy to Clipboard">';
        $html .= '      <span class="icon-copy" aria-hidden="true"></span> Copy to google Auth';
        $html .= '  </button>';
        $html .= '</div>';

        return $html;
    }
}