<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.auth_google_jokovlog
 * @author      Jokovlog | Joko Supriyanto | Universitas Siber Muhammadiyah
 * @copyright   Copyright (C) 2025 Jokovlog. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Event\Event;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Event\User\LoginEvent;

class PlgSystemAuth_google_jokovlog extends CMSPlugin
{
    private function getLoginButtonHtml(): string
    {
        $clientId = $this->params->get('google_client_id');
        if (empty($clientId)) {
            return '';
        }

        $app = Factory::getApplication();
        $state = 'site'; // Default state

        if ($app->isClient('administrator')) {
            $redirectUri = rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
            $state = 'admin';
        } else {
            $redirectUri = rtrim(Uri::root(), '/') . '/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
        }

        $googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'scope'         => 'openid email profile',
            'access_type'   => 'online',
            'prompt'        => 'select_account',
            'state'         => $state,
        ]);
        $html = '<div class="google-login-button" style="text-align:center; margin: 1rem 0; padding: 1rem 0; border-top: 1px solid #eee;">';
        $html .= '<a href="' . htmlspecialchars($googleAuthUrl, ENT_QUOTES, 'UTF-8') . '" style="display:block; margin: 0 auto; width: 220px; height: 46px; background-image: url(\'https://developers.google.com/identity/images/btn_google_signin_dark_normal_web.png\'); background-size: contain; background-repeat: no-repeat; background-position: center;"></a>';
        $html .= '</div>';
        return $html;
    }

    public function onBeforeCompileHead()
    {
        $app = Factory::getApplication();
        $googleButtonHtml = $this->getLoginButtonHtml();

        if (!empty($googleButtonHtml)) {
            $moduleTarget    = $this->params->get('module_target', '.mod-login__options');
            $componentTarget = $this->params->get('component_target', '.com-users-login__reset');
            $adminTarget     = $this->params->get('admin_target', '.mt-4');
            $escapedHtml = json_encode($googleButtonHtml);

            $script = "
                document.addEventListener('DOMContentLoaded', function() {
                    const moduleTarget = document.querySelector('{$moduleTarget}');
                    if (moduleTarget) {
                        moduleTarget.insertAdjacentHTML('beforebegin', {$escapedHtml});
                    }
                    const componentTarget = document.querySelector('{$componentTarget}');
                    if (componentTarget) {
                        componentTarget.insertAdjacentHTML('beforebegin', {$escapedHtml});
                    }
                    const adminTarget = document.querySelector('{$adminTarget}');
                    if (adminTarget) {
                        adminTarget.insertAdjacentHTML('beforebegin', {$escapedHtml});
                    }
                });
            ";

            $app->getDocument()->addScriptDeclaration($script);
        }
    }

    public function onContentPrepare($context, &$row, &$params, $page = 0)
    {
        if (!isset($row->text) || strpos($row->text, '{google_login}') === false) {
            return;
        }
        $row->text = str_replace('{google_login}', $this->getLoginButtonHtml(), $row->text);
    }

    private function displayErrorPage(string $title, string $message): void
    {
        ob_clean();
        include __DIR__ . '/tmpl/error.php';
        Factory::getApplication()->close();
    }

    public function onAjaxAuth_google_jokovlog()
    {
        $app = Factory::getApplication();
        $input = $app->input;
        $code = $input->get('code', '', 'string');
        $state = $input->get('state', 'site', 'string');

        if ($state === 'admin') {
            $isAdministratorContext = true;
            $redirectUri = rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
        } else {
            $isAdministratorContext = false;
            $redirectUri = rtrim(Uri::root(), '/') . '/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
        }

        if (empty($code)) {
            $this->displayErrorPage('Authentication Failed', 'Google did not provide an authorization code. Please try again.');
            return;
        }

        $clientId = $this->params->get('google_client_id');
        $clientSecret = $this->params->get('google_client_secret');

        $tokenUrl = 'https://oauth2.googleapis.com/token';
        $tokenParams = ['code' => $code, 'client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code'];

        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL => $tokenUrl, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($tokenParams), CURLOPT_RETURNTRANSFER => true, CURLOPT_FAILONERROR => true]);
        $tokenResponse = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->displayErrorPage('Communication Error', 'Failed to connect to Google server for verification. Details:' . $error);
            return;
        }
        curl_close($ch);

        $tokenData = json_decode($tokenResponse, true);
        if (empty($tokenData['access_token'])) {
            $this->displayErrorPage('Invalid Token', 'Failed to get access token from Google. The response from the server is invalid.');
            return;
        }

        $userInfoUrl = 'https://www.googleapis.com/oauth2/v3/userinfo?access_token=' . $tokenData['access_token'];
        $userInfoResponse = file_get_contents($userInfoUrl);
        $userInfo = json_decode($userInfoResponse, true);

        if (empty($userInfo['email'])) {
            $this->displayErrorPage('User Information Failed to Load', 'Unable to retrieve your profile information from Google.');
            return;
        }

        $allowedList = trim($this->params->get('allowed_google_accounts', ''));
        if (!empty($allowedList)) {
            $userEmail = $userInfo['email'];
            $allowedEntries = array_map('trim', explode(',', $allowedList));
            $isAllowed = false;

            foreach ($allowedEntries as $entry) {
                if (strpos($entry, '@') === 0) {
                    if (substr($userEmail, -strlen($entry)) === $entry) {
                        $isAllowed = true;
                        break;
                    }
                }
                elseif (strtolower($userEmail) === strtolower($entry)) {
                    $isAllowed = true;
                    break;
                }
            }

            if (!$isAllowed) {
                $this->displayErrorPage('Login Denied', 'Your Google account is not authorized to access this site.');
                return;
            }
        }

        $user = $this->getUserByEmailFromDb($userInfo['email']);
        if (!$user) {
            if (!$this->params->get('allow_user_creation', 0)) {
                $this->displayErrorPage('Login Failed', 'This Google account is not registered on our site. New user registration via Google is currently disabled.');
                return;
            }
            $user = $this->createUser($userInfo, $isAdministratorContext);
        }

        if (!$user || !$user->id) {
             $this->displayErrorPage('Account Error', 'Failed to log in or create a new account for you. Please contact the administrator.');
            return;
        }

        $this->loginUser($user, $isAdministratorContext);
    }

    private function getUserByEmailFromDb(string $email): ?User
    {
        $db = Factory::getDbo();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('email') . ' = ' . $db->quote($email));
        $db->setQuery($query);
        try {
            $userId = $db->loadResult();
        } catch (\Exception $e) {
            return null;
        }
        if ($userId) {
            return User::getInstance((int) $userId);
        }
        return null;
    }

    private function createUser(array $userInfo, bool $isAdministratorContext): ?User
    {
        $user = new User();

        $username = $userInfo['email'];
        if (UserHelper::getUserId($username)) {
            return null;
        }

        $defaultGroupId = 2;

        $userData = [
            'name'      => $userInfo['name'],
            'username'  => $username,
            'email'     => $userInfo['email'],
            'password'  => UserHelper::hashPassword(UserHelper::genRandomPassword(12)),
            'groups'    => [$defaultGroupId],
            'block'     => 0,
            'sendEmail' => 0
        ];

        if (!$user->bind($userData) || !$user->save()) {
           return null;
        }

        return $user;
    }

    private function loginUser(User $user, bool $isAdministratorContext): void
    {
        // 1. Validasi awal pengguna (sama untuk semua versi)
        if ($user->block) {
            $this->displayErrorPage('Login Ditolak', 'Akun Anda telah diblokir. Silakan hubungi administrator.');
            return;
        }

        if ($user->activation) {
            $this->displayErrorPage('Login Ditolak', 'Akun Anda belum diaktifkan. Silakan periksa email Anda.');
            return;
        }

        if ($isAdministratorContext && !$user->authorise('core.login.admin')) {
            $this->displayErrorPage('Login Ditolak', 'Anda tidak memiliki izin untuk mengakses area administrator.');
            return;
        }

        // 2. Persiapan Aplikasi dan Sesi (sama untuk semua versi)
        $app     = Factory::getApplication();
        $session = Factory::getSession();

        // Buat sesi baru untuk pengguna yang login
        $session->fork();
        $session->set('user', $user);

        if ($isAdministratorContext) {
            $session->set('clientid', 1);
        }

        // =================================================================
        // == AWAL BLOK DETEKSI VERSI JOOMLA ==
        // =================================================================
        
        // Periksa apakah versi Joomla saat ini adalah 5.0 atau lebih baru.
        if (defined('JVERSION') && version_compare(JVERSION, '5.0', '>=')) {
            
            // --- JALUR EKSEKUSI UNTUK JOOMLA 5 ---
            try {
                $this->getDispatcher()->dispatch(
                    'onUserLogin',
                    new Event('onUserLogin', ['user' => $user, 'options' => ['clientid' => $isAdministratorContext ? 1 : 0]])
                );
            } catch (\TypeError $e) {
                // Menangani error spesifik di J5 di mana dispatcher mengharapkan objek event yang berbeda.
                if (strpos($e->getMessage(), 'must be of type Joomla\\CMS\\Event\\User\\LoginEvent') !== false) {
                    $profileUrl = 'index.php?option=com_users&view=profile';
                    $app->redirect(Route::_($profileUrl, false));
                    $app->close();
                } else {
                    // Lemparkan kembali error lain yang tidak terduga.
                    throw $e;
                }
            }
        } else {

            // --- JALUR EKSEKUSI UNTUK JOOMLA 4 (dan J3) ---
            $options = ['clientid' => $isAdministratorContext ? 1 : 0];

            // Cek apakah class LoginEvent ada (ini menandakan J4 atau lebih baru).
            if (class_exists('Joomla\\CMS\\Event\\User\\LoginEvent')) {
                // Gunakan metode modern untuk J4/J5 untuk mencegah error.
                $event = new LoginEvent($user, $options);
            } else {
                // Metode fallback jika kelas tidak ada (untuk Joomla 3).
                $userArray = (array) $user;
                $event     = new Event('onUserLogin', ['user' => $userArray, 'options' => $options]);
            }

            try {
                // Jalankan event dengan format yang sudah dijamin benar.
                $this->getDispatcher()->dispatch('onUserLogin', $event);
            } catch (\Exception $e) {
                // Jaring pengaman jika ada error dari plugin lain.
                $this->displayErrorPage('Proses Login Gagal', 'Terjadi kesalahan tak terduga. Detail: ' . $e->getMessage());
                return;
            }
        }
        
        // =================================================================
        // == AKHIR BLOK DETEKSI VERSI JOOMLA ==
        // =================================================================

        // 3. Tindakan Pasca-Login (sama untuk semua versi)
        try {
            $user->setLastVisit();
            $user->save();
        } catch (\Exception $e) {
            // Abaikan jika gagal menyimpan last visit, yang terpenting user sudah login.
        }

        // Alihkan pengguna ke halaman yang sesuai.
        $returnUrl = $isAdministratorContext ? 'index.php?option=com_cpanel' : 'index.php?option=com_users&view=profile';
        $app->redirect(Route::_($returnUrl, false));
        $app->close(); // Pastikan script berhenti setelah redirect
    }
}
