<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Tests\Functional;

use Mautic\CoreBundle\Helper\PathsHelper;
use Mautic\CoreBundle\Helper\ThemeHelper;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\EmailBundle\Entity\Email;
use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Entity\Plugin;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use MauticPlugin\GrapesJsBuilderBundle\Entity\GrapesJsBuilder;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The whole path through Mautic: button, form, theme on disk, and the theme loading in the builder.
 * Themes are written to the real themes folder, under a random name, and removed afterwards.
 */
final class ConvertFunctionalTest extends MauticMysqlTestCase
{
    private const MJML = '<mjml><mj-body><mj-section><mj-column>'
        .'<mj-image src="/themes/brienz/assets/sign.jpeg" alt="Sign"/>'
        .'<mj-text>Hello {contactfield=firstname|there}, {{ literal }}</mj-text>'
        .'</mj-column></mj-section></mj-body></mjml>';

    private string $name;

    private string $key;

    private bool $backupDirExisted;

    private Integration $emailToTheme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = 'ZZ E2T Test '.bin2hex(random_bytes(4));
        $this->key  = strtolower(str_replace(' ', '-', $this->name));
        $this->publishIntegration('GrapesJS Builder', 'GrapesJsBuilderBundle', 'grapesjsbuilder');
        $this->emailToTheme = $this->publishIntegration('Email to Theme', 'EmailToThemeBundle', 'EmailToTheme');
        // Keep backups out of the default folder, which may not exist on the test machine.
        $_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE] = 'true';
        $this->emailToTheme->setFeatureSettings(['integration' => ['backup_dir' => sys_get_temp_dir().'/e2t-test-backups']]);
        $this->em->flush();
        $this->backupDirExisted = is_dir($this->backupDir());
    }

    protected function beforeTearDown(): void
    {
        $_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE] = 'true';
        $fs = new Filesystem();
        $fs->remove($this->themesDir().'/'.$this->key);
        $fs->remove(glob($this->backupDir().'/'.$this->key.'-*.zip') ?: []);
        // Tests usually run as root: a backup folder they create would be unwritable for the web server.
        if (!$this->backupDirExisted && is_dir($this->backupDir())) {
            $fs->remove($this->backupDir());
        }
    }

    public function testCreatesAThemeThatTheBuilderCanLoad(): void
    {
        $email = $this->email(self::MJML);

        $crawler = $this->client->request('GET', '/s/emails/view/'.$email->getId());
        self::assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('a[href$="/s/email-to-theme/'.$email->getId().'/new"]'), 'the email page offers "Save as new theme"');

        $crawler = $this->client->request('GET', '/s/email-to-theme/'.$email->getId().'/new');
        self::assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('select[name="email_to_theme_new[target]"]'), 'the new-theme form has no theme picker');
        $form = $crawler->filter('form[name=email_to_theme_new]')->form();
        $form['email_to_theme_new[name]']->setValue($this->name);
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        $this->assertStringContainsString('created with 1 image', (string) $this->client->getResponse()->getContent());

        $dir = $this->themesDir().'/'.$this->key;
        $this->assertFileExists($dir.'/assets/sign.jpg');
        $this->assertFileEquals($this->themesDir().'/brienz/assets/sign.jpeg', $dir.'/assets/sign.jpg');
        $this->assertFileExists($dir.'/thumbnail.png');

        // Rendered the way the GrapesJS builder loads a theme (sandboxed Twig).
        $html = self::getContainer()->get(ThemeHelper::class)->renderThemeTemplate('@themes/'.$this->key.'/html/email.html.twig', ['template' => $this->key]);
        $this->assertStringStartsWith('<mjml>', $html);
        $this->assertStringContainsString('Hello {contactfield=firstname|there}, {{ literal }}', (string) $html);
        $this->assertMatchesRegularExpression('#src="https?://[^"]+/themes/'.preg_quote($this->key, '#').'/assets/sign\.jpg(\?[^"]*)?"#', $html);

        // And it is offered when creating an email.
        $installed = self::getContainer()->get(ThemeHelper::class)->getInstalledThemes('email', false, true);
        $this->assertSame($this->name, $installed[$this->key] ?? null);
    }

    public function testUpdatesAnExistingThemeWithABackupAndThumbnail(): void
    {
        $fs  = new Filesystem();
        $dir = $this->themesDir().'/'.$this->key;
        $fs->dumpFile($dir.'/config.json', (string) json_encode(['name' => $this->name, 'builder' => ['grapesjsbuilder'], 'features' => ['email']]));
        $fs->dumpFile($dir.'/html/email.html.twig', '<mjml><mj-body></mj-body></mjml>');

        $email  = $this->email(self::MJML);
        $upload = sys_get_temp_dir().'/e2t-thumb-'.bin2hex(random_bytes(4)).'.png';
        imagepng(imagecreatetruecolor(300, 200), $upload);

        $crawler = $this->client->request('GET', '/s/emails/view/'.$email->getId());
        $this->assertCount(1, $crawler->filter('a[href$="/s/email-to-theme/'.$email->getId().'/update"]'), 'the email page offers "Update theme"');

        $crawler = $this->client->request('GET', '/s/email-to-theme/'.$email->getId().'/update');
        $this->assertCount(0, $crawler->filter('input[name="email_to_theme_update[name]"]'), 'the update form has no name field');
        $form    = $crawler->filter('form[name=email_to_theme_update]')->form();
        $target    = $form['email_to_theme_update[target]'];
        $thumbnail = $form['email_to_theme_update[thumbnail]'];
        $this->assertInstanceOf(ChoiceFormField::class, $target);
        $this->assertInstanceOf(FileFormField::class, $thumbnail);
        $target->select($this->key);
        $thumbnail->upload($upload);
        $this->client->submit($form);
        @unlink($upload);

        self::assertResponseIsSuccessful();
        $this->assertStringContainsString('updated with 1 image', (string) $this->client->getResponse()->getContent());
        $this->assertStringContainsString('Hello {contactfield=firstname|there}', (string) file_get_contents($dir.'/html/email.html.twig'));
        $this->assertSame([300, 200], array_slice((array) getimagesize($dir.'/thumbnail.png'), 0, 2));

        $backups = glob($this->backupDir().'/'.$this->key.'-*.zip') ?: [];
        $this->assertCount(1, $backups);
        $zip = new \ZipArchive();
        $zip->open($backups[0]);
        $this->assertSame('<mjml><mj-body></mj-body></mjml>', $zip->getFromName($this->key.'/html/email.html.twig'));
    }

    public function testStockThemesAreNotOfferedForUpdate(): void
    {
        (new Filesystem())->dumpFile($this->themesDir().'/'.$this->key.'/config.json', (string) json_encode(['name' => $this->name, 'builder' => ['grapesjsbuilder'], 'features' => ['email']]));

        $crawler = $this->client->request('GET', '/s/email-to-theme/'.$this->email(self::MJML)->getId().'/update');

        $options = $crawler->filter('select[name="email_to_theme_update[target]"] option')->extract(['value']);
        $this->assertContains($this->key, $options);
        $this->assertNotContains('brienz', $options);
    }

    public function testEmailsWithoutMjmlCannotBeConverted(): void
    {
        $email = $this->email(null);

        $crawler = $this->client->request('GET', '/s/emails/view/'.$email->getId());
        $this->assertCount(0, $crawler->filter('a[href*="/s/email-to-theme/'.$email->getId().'/"]'));

        $this->client->request('GET', '/s/email-to-theme/'.$email->getId().'/new');
        self::assertResponseIsSuccessful();
        $this->assertStringContainsString('cannot be saved as a theme', (string) $this->client->getResponse()->getContent());
    }

    public function testTheNameMustBeFreeAndPresent(): void
    {
        (new Filesystem())->mkdir($this->themesDir().'/'.$this->key);
        $email = $this->email(self::MJML);

        $crawler = $this->client->request('GET', '/s/email-to-theme/'.$email->getId().'/new');
        $form    = $crawler->filter('form[name=email_to_theme_new]')->form();
        $form['email_to_theme_new[name]']->setValue($this->name);
        $crawler = $this->client->submit($form);
        $this->assertStringContainsString('already exists', $crawler->filter('form[name=email_to_theme_new]')->text());

        $form['email_to_theme_new[name]']->setValue('  ');
        $crawler = $this->client->submit($form);
        $this->assertStringContainsString('Enter a name for the theme', $crawler->filter('form[name=email_to_theme_new]')->text());
    }

    public function testSettingsAreOnTheIntegrationFeaturesTab(): void
    {
        $this->emailToTheme->setFeatureSettings([]);
        $this->em->flush();

        $this->client->request('GET', '/s/integration/EmailToTheme/config');
        self::assertResponseIsSuccessful();

        $html = (string) $this->client->getResponse()->getContent();
        foreach (['max_image_size', 'fetch_remote', 'backup_dir'] as $field) {
            $this->assertStringContainsString('[featureSettings][integration]['.$field.']', $html);
        }
        $this->assertStringContainsString('value="'.SettingsService::DEFAULT_BACKUP_DIR.'"', $html, 'defaults are prefilled with an absolute backup folder');
        $this->assertStringContainsString('Must be an absolute path', $html, 'the backup folder field explains the absolute path rule');
    }

    public function testBackupDirIsReadOnlyWithoutTheEnvVariable(): void
    {
        unset($_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE]);

        $crawler = $this->client->request('GET', '/s/integration/EmailToTheme/config');
        self::assertResponseIsSuccessful();

        $field = $crawler->filter('input[name="integration_config[featureSettings][integration][backup_dir]"]');
        $this->assertCount(1, $field);
        $this->assertSame('readonly', $field->attr('readonly'));
        $this->assertSame(SettingsService::DEFAULT_BACKUP_DIR, $field->attr('value'), 'a saved folder is not shown while locked');
        $this->assertStringContainsString(SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE.'=true', $crawler->text());
        $this->assertSame(SettingsService::DEFAULT_BACKUP_DIR, self::getContainer()->get(SettingsService::class)->getBackupDir());
    }

    public function testBackupDirIsEditableWithTheEnvVariable(): void
    {
        $crawler = $this->client->request('GET', '/s/integration/EmailToTheme/config');
        self::assertResponseIsSuccessful();

        $field = $crawler->filter('input[name="integration_config[featureSettings][integration][backup_dir]"]');
        $this->assertCount(1, $field);
        $this->assertNull($field->attr('readonly'));
        $this->assertSame(sys_get_temp_dir().'/e2t-test-backups', $field->attr('value'));
    }

    public function testNothingIsOfferedUntilTheIntegrationIsPublished(): void
    {
        $this->emailToTheme->setIsPublished(false);
        $this->em->flush();
        $email = $this->email(self::MJML);

        $crawler = $this->client->request('GET', '/s/emails/view/'.$email->getId());
        $this->assertCount(0, $crawler->filter('a[href*="/s/email-to-theme/'.$email->getId().'/"]'));

        $this->client->request('GET', '/s/email-to-theme/'.$email->getId().'/new');
        self::assertResponseStatusCodeSame(404);
    }

    private function email(?string $mjml): Email
    {
        $email = new Email();
        $email->setName('Source '.$this->name);
        $email->setSubject('Subject');
        $email->setTemplate('blank');
        $email->setEmailType('template');
        $email->setCustomHtml('<html><body>Hello</body></html>');
        $this->em->persist($email);

        if (null !== $mjml) {
            $builder = new GrapesJsBuilder();
            $builder->setEmail($email);
            $builder->setCustomMjml($mjml);
            $this->em->persist($builder);
        }
        $this->em->flush();

        return $email;
    }

    private function publishIntegration(string $pluginName, string $bundle, string $name): Integration
    {
        $plugin = new Plugin();
        $plugin->setName($pluginName);
        $plugin->setBundle($bundle);
        $this->em->persist($plugin);

        $integration = new Integration();
        $integration->setPlugin($plugin);
        $integration->setIsPublished(true);
        $integration->setName($name);
        $this->em->persist($integration);
        $this->em->flush();

        return $integration;
    }

    private function backupDir(): string
    {
        return self::getContainer()->get(SettingsService::class)->getBackupDir();
    }

    private function themesDir(): string
    {
        return self::getContainer()->get(PathsHelper::class)->getThemesPath();
    }
}
