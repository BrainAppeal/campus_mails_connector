<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Domain\Model;

// TYPO3 13 only knows this namespace, TYPO3 14 supports it as alias of TYPO3\CMS\Extbase\Attribute
use TYPO3\CMS\Extbase\Annotation\ORM\Lazy;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Newsletter imported from Campus Mails
 */
class Newsletter extends AbstractEntity
{
    protected string $subject = '';

    protected string $slug = '';

    protected ?\DateTime $dispatchedAt = null;

    protected string $webViewUrl = '';

    protected string $html = '';

    /**
     * @var ObjectStorage<FileReference>
     */
    #[Lazy]
    protected ObjectStorage $images;

    /**
     * @var ObjectStorage<FileReference>
     */
    #[Lazy]
    protected ObjectStorage $attachments;

    /**
     * @var ObjectStorage<FileReference>
     */
    #[Lazy]
    protected ObjectStorage $inlineFiles;

    protected int $cmMandatorId = 0;

    protected string $cmMandatorName = '';

    protected string $cmImportSource = '';

    protected string $cmImportKey = '';

    public function __construct()
    {
        $this->initializeObject();
    }

    public function initializeObject(): void
    {
        $this->images = new ObjectStorage();
        $this->attachments = new ObjectStorage();
        $this->inlineFiles = new ObjectStorage();
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDispatchedAt(): ?\DateTime
    {
        return $this->dispatchedAt;
    }

    /**
     * Public web view in Campus Mails; expires after some time and should not be linked on the website
     */
    public function getWebViewUrl(): string
    {
        return $this->webViewUrl;
    }

    /**
     * Complete HTML document of the newsletter with URLs pointing to the local files.
     * Render it isolated from the page, e.g. in a sandboxed iframe.
     */
    public function getHtml(): string
    {
        return $this->html;
    }

    /**
     * @return ObjectStorage<FileReference>
     */
    public function getImages(): ObjectStorage
    {
        return $this->images;
    }

    /**
     * @return ObjectStorage<FileReference>
     */
    public function getAttachments(): ObjectStorage
    {
        return $this->attachments;
    }

    /**
     * @return ObjectStorage<FileReference>
     */
    public function getInlineFiles(): ObjectStorage
    {
        return $this->inlineFiles;
    }

    public function getCmMandatorId(): int
    {
        return $this->cmMandatorId;
    }

    public function getCmMandatorName(): string
    {
        return $this->cmMandatorName;
    }

    public function getCmImportSource(): string
    {
        return $this->cmImportSource;
    }

    public function getCmImportKey(): string
    {
        return $this->cmImportKey;
    }
}
