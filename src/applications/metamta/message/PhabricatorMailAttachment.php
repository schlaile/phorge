<?php

final class PhabricatorMailAttachment extends Phobject {

  private $data;
  private $filename;
  private $mimetype;
  private $file;
  private $contentID;
  private $fallbackURI;
  private $sourceFile;

  public function __construct($data, $filename, $mimetype) {
    $this->setData($data);
    $this->setFilename($filename);
    $this->setMimeType($mimetype);
  }

  public function getData() {
    return $this->data;
  }

  public function setData($data) {
    $this->data = $data;
    return $this;
  }

  public function getFilename() {
    return $this->filename;
  }

  public function setFilename($filename) {
    $this->filename = $filename;
    return $this;
  }

  public function getMimeType() {
    return $this->mimetype;
  }

  public function setMimeType($mimetype) {
    $this->mimetype = $mimetype;
    return $this;
  }

  /**
   * Make this an inline attachment: an image the HTML body shows with
   * "cid:<ID>". Mail without an HTML body does not carry it.
   *
   * @param string|null $content_id Content ID, without angle brackets.
   * @return $this
   */
  public function setContentID($content_id) {
    $this->contentID = $content_id;
    return $this;
  }

  /**
   * @return string|null Content ID of an inline attachment, else null.
   */
  public function getContentID() {
    return $this->contentID;
  }

  /**
   * @return bool
   */
  public function isInline() {
    return ($this->contentID !== null);
  }

  /**
   * For an inline attachment: an absolute URI of the same image, which the
   * HTML body uses instead of "cid:" if the mailer can not send inline
   * attachments.
   *
   * @param string|null $uri
   * @return $this
   */
  public function setFallbackURI($uri) {
    $this->fallbackURI = $uri;
    return $this;
  }

  /**
   * @return string|null
   */
  public function getFallbackURI() {
    return $this->fallbackURI;
  }

  /**
   * Send the data of a file which exists anyway (like a profile picture)
   * instead of a copy. Unlike normal attachments, the mail does not own
   * this file: it is neither attached to the mail nor destroyed with it.
   *
   * @param PhabricatorFile $file
   * @return $this
   */
  public function setSourceFile(PhabricatorFile $file) {
    $this->sourceFile = $file;
    return $this;
  }

  public function toDictionary() {
    if ($this->sourceFile) {
      return array(
        'filename' => $this->getFilename(),
        'mimetype' => $this->getMimeType(),
        'sourceFilePHID' => $this->sourceFile->getPHID(),
        'contentID' => $this->getContentID(),
        'fallbackURI' => $this->getFallbackURI(),
      );
    }

    if (!$this->file) {
      $iterator = new ArrayIterator(array($this->getData()));

      $source = id(new PhabricatorIteratorFileUploadSource())
        ->setName($this->getFilename())
        ->setViewPolicy(PhabricatorPolicies::POLICY_NOONE)
        ->setMIMEType($this->getMimeType())
        ->setIterator($iterator);

      $this->file = $source->uploadFile();
    }

    return array(
      'filename' => $this->getFilename(),
      'mimetype' => $this->getMimeType(),
      'filePHID' => $this->file->getPHID(),
      'contentID' => $this->getContentID(),
      'fallbackURI' => $this->getFallbackURI(),
    );
  }

  public static function newFromDictionary(array $dict) {
    $file = null;
    $source_file = null;

    $file_phid = idx($dict, 'filePHID');
    $source_phid = idx($dict, 'sourceFilePHID');
    if ($source_phid) {
      $source_file = id(new PhabricatorFileQuery())
        ->setViewer(PhabricatorUser::getOmnipotentUser())
        ->withPHIDs(array($source_phid))
        ->executeOne();
      if ($source_file) {
        $dict['data'] = $source_file->loadFileData();
      }
    } else if ($file_phid) {
      $file = id(new PhabricatorFileQuery())
        ->setViewer(PhabricatorUser::getOmnipotentUser())
        ->withPHIDs(array($file_phid))
        ->executeOne();
      if ($file) {
        $dict['data'] = $file->loadFileData();
      }
    }

    $attachment = new self(
      idx($dict, 'data'),
      idx($dict, 'filename'),
      idx($dict, 'mimetype'));

    if ($file) {
      $attachment->file = $file;
    }

    if ($source_file) {
      $attachment->sourceFile = $source_file;
    }

    $attachment->setContentID(idx($dict, 'contentID'));
    $attachment->setFallbackURI(idx($dict, 'fallbackURI'));

    return $attachment;
  }

}
