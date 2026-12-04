<?php

final class PhabricatorFileUICurtainListController
  extends PhabricatorFileController {

  public function shouldAllowPublic() {
    return true;
  }

  public function handleRequest(AphrontRequest $request) {
    $viewer = $request->getViewer();

    $object_phid = $request->getURIData('phid');

    $object = id(new PhabricatorObjectQuery())
      ->setViewer($viewer)
      ->withPHIDs(array($object_phid))
      ->executeOne();
    if (!$object) {
      return new Aphront404Response();
    }

    $attachments = id(new PhabricatorFileAttachmentQuery())
      ->setViewer($viewer)
      ->withObjectPHIDs(array($object->getPHID()))
      ->needFiles(true)
      ->execute();

    $handles = $viewer->loadHandles(array($object_phid));
    $object_handle = $handles[$object_phid];

    $file_phids = mpull($attachments, 'getFilePHID');
    $file_handles = $viewer->loadHandles($file_phids);

    $preview = PhabricatorFileTransform::getTransformByKey(
      PhabricatorFileThumbnailTransform::TRANSFORM_PREVIEW);

    // Images show as a grid of previews, other files as a list below.
    $tiles = array();
    $other_count = 0;
    $list = id(new PHUIObjectItemListView())
      ->setUser($viewer);
    foreach ($attachments as $attachment) {
      $file_phid = $attachment->getFilePHID();
      $handle = $file_handles[$file_phid];
      $file = $attachment->getFile();

      if ($file && $file->isViewableImage() &&
          $file->isTransformableImage()) {
        $tiles[] = phutil_tag(
          'a',
          array(
            'class' => 'file-curtain-list-tile',
            'href' => $handle->getURI(),
            'title' => $handle->getFullName(),
          ),
          array(
            phutil_tag(
              'span',
              array('class' => 'file-curtain-list-tile-image'),
              phutil_tag(
                'img',
                array(
                  'src' => $file->getURIForTransform($preview),
                  'alt' => $handle->getFullName(),
                  'loading' => 'lazy',
                ))),
            phutil_tag(
              'span',
              array('class' => 'file-curtain-list-tile-name'),
              $handle->getFullName()),
          ));
        continue;
      }

      $item = id(new PHUIObjectItemView())
        ->setHeader($handle->getFullName())
        ->setHref($handle->getURI())
        ->setDisabled($handle->isDisabled());

      if ($handle->getImageURI()) {
        $item->setImageURI($handle->getImageURI());
      }

      $list->addItem($item);
      $other_count++;
    }

    $dialog = $this->newDialog()
      ->setViewer($viewer)
      ->setTitle(pht('Referenced Files'))
      ->addCancelButton($object_handle->getURI(), pht('Close'));

    if (!$tiles) {
      return $dialog
        ->setWidth(AphrontDialogView::WIDTH_FORM)
        ->setObjectList($list);
    }

    require_celerity_resource('file-curtain-list-css');
    $dialog
      ->setWidth(AphrontDialogView::WIDTH_FULL)
      ->appendChild(
        phutil_tag(
          'div',
          array('class' => 'file-curtain-list-grid'),
          $tiles));
    if ($other_count) {
      $dialog->setObjectList($list);
    }
    return $dialog;
  }

}
