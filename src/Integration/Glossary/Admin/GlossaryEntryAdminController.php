<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Admin;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Integration\Glossary\GlossaryImporter;
use InvalidArgumentException;
use LogicException;
use Sonata\AdminBundle\Controller\CRUDController;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @extends CRUDController<\Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntry>
 */
class GlossaryEntryAdminController extends CRUDController
{
    private const string CSRF_ID = 'hg_auto_translation_glossary';

    private GlossaryImporter $importer;

    #[Required]
    public function setImporter(GlossaryImporter $importer): void
    {
        $this->importer = $importer;
    }

    /**
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    public function syncAction(Request $request): Response
    {
        $this->admin->checkAccess('sync');
        $admin = $this->glossaryAdmin();
        if ($request->isMethod('POST') && $this->isCsrfTokenValid(self::CSRF_ID, (string) $request->request->get('_token'))) {
            $admin->synchronize();
        }

        return $this->redirect($admin->generateUrl('list'));
    }

    /**
     * @throws BadRequestException
     * @throws LogicException
     * @throws MissingResourceException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function importAction(Request $request): Response
    {
        $this->admin->checkAccess('import');
        $admin = $this->glossaryAdmin();

        if ($request->isMethod('POST') && $this->isCsrfTokenValid(self::CSRF_ID, (string) $request->request->get('_token'))) {
            $file = $request->files->get('file');
            $from = (string) $request->request->get('from');
            $to = (string) $request->request->get('to');
            if ($file instanceof UploadedFile && $file->isValid() && '' !== $from && '' !== $to && $from !== $to) {
                $result = $this->importer->import((string) $file->getContent(), $from, $to);
                $this->addFlash('sonata_flash_success', $this->trans('hg_auto_translation.glossary.imported', ['%count%' => $result['imported']], 'HgabkaAutoTranslationBundle'));
                if ([] !== $result['skipped']) {
                    $this->addFlash('sonata_flash_error', $this->trans('hg_auto_translation.glossary.skipped', ['%terms%' => implode(', ', $result['skipped'])], 'HgabkaAutoTranslationBundle'));
                }
                $admin->synchronize();

                return $this->redirect($admin->generateUrl('list'));
            }
            $this->addFlash('sonata_flash_error', $this->trans('hg_auto_translation.glossary.import_invalid', [], 'HgabkaAutoTranslationBundle'));
        }

        return $this->renderWithExtraParams('@HgabkaAutoTranslation/glossary/import.html.twig', [
            'action' => 'import',
            'languages' => $admin->getLanguageChoices(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws AccessDeniedException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    public function batchActionDelete(ProxyQueryInterface $query): Response
    {
        $response = parent::batchActionDelete($query);
        // the batch delete goes around the hooks of the admin
        $this->glossaryAdmin()->synchronize();

        return $response;
    }

    private function glossaryAdmin(): GlossaryEntryAdmin
    {
        assert($this->admin instanceof GlossaryEntryAdmin);

        return $this->admin;
    }
}
