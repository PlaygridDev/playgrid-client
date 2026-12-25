<?php

namespace Modules\Plugins\Support\Attachments;

class AttachmentException extends \RuntimeException
{

    const UPLOAD = 'upload';
    const TYPE = 'type';
    const SIZE = 'size';
    const COUNT = 'count';
    const STORAGE = 'storage';
    const CHECKSUM = 'checksum';

    private $reason;
    private $fileName;

    public function __construct(string $reason, string $fileName = '', int $uploadError = 0)
    {
        parent::__construct($reason, $uploadError);
        $this->reason = $reason;
        $this->fileName = $fileName;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

}
