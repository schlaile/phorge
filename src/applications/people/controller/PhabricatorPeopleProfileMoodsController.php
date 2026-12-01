<?php

/**
 * Pictures of a user for moods (see PhabricatorUserMood): upload or remove
 * one per mood. Same rights as the profile picture.
 */
final class PhabricatorPeopleProfileMoodsController
  extends PhabricatorPeopleProfileController {

  public function handleRequest(AphrontRequest $request) {
    $viewer = $this->getViewer();
    $user = id(new PhabricatorPeopleQuery())
      ->setViewer($viewer)
      ->withIDs(array($request->getURIData('id')))
      ->needProfileImage(true)
      ->requireCapabilities(
        array(
          PhabricatorPolicyCapability::CAN_VIEW,
          PhabricatorPolicyCapability::CAN_EDIT,
        ))
      ->executeOne();
    if (!$user) {
      return new Aphront404Response();
    }
    $this->setUser($user);
    $done_uri = '/p/'.$user->getUserName().'/';
    $moods = PhabricatorUserMood::getMoods();

    $rows = id(new PhabricatorUserMoodImage())->loadAllWhere(
      'userPHID = %s',
      $user->getPHID());
    $rows = mpull($rows, null, 'getMood');

    $xform = PhabricatorFileTransform::getTransformByKey(
      PhabricatorFileThumbnailTransform::TRANSFORM_PROFILE);
    $errors = array();

    if ($request->isFormPost()) {
      foreach ($moods as $key => $spec) {
        $row = idx($rows, $key);
        if ($request->getBool('remove_'.$key) && $row) {
          $row->delete();
          continue;
        }
        if (!$request->getFileExists('mood_'.$key)) {
          continue;
        }
        $file = PhabricatorFile::newFromPHPUpload(
          $_FILES['mood_'.$key],
          array(
            'authorPHID' => $viewer->getPHID(),
            'canCDN' => true,
          ));
        if (!$file->isTransformableImage()) {
          $errors[] = pht('%s: not an image this server can use.',
            $spec['name']);
          continue;
        }
        $xformed = $xform->getOrExecuteTransformExplicit($file);
        $xformed->attachToObject($user->getPHID());
        if (!$row) {
          $row = id(new PhabricatorUserMoodImage())
            ->setUserPHID($user->getPHID())
            ->setMood($key);
        }
        $row->setFilePHID($xformed->getPHID())->save();
      }
      if (!$errors) {
        return id(new AphrontRedirectResponse())->setURI($done_uri);
      }
    }

    $files = array();
    if ($rows) {
      $files = id(new PhabricatorFileQuery())
        ->setViewer($viewer)
        ->withPHIDs(mpull($rows, 'getFilePHID'))
        ->execute();
      $files = mpull($files, null, 'getPHID');
    }

    $form = id(new AphrontFormView())
      ->setUser($viewer)
      ->setEncType('multipart/form-data')
      ->appendRemarkupInstructions(pht(
        'Pictures for moods are shown instead of the profile picture where '.
        'an application asks for a mood (for example, a reviewer that is '.
        'pleased with what it checked). Moods without a picture show the '.
        'profile picture.'));
    foreach ($moods as $key => $spec) {
      $row = idx($rows, $key);
      $file = $row ? idx($files, $row->getFilePHID()) : null;
      $current = null;
      if ($file) {
        $current = array(
          phutil_tag('img', array(
            'src' => $file->getBestURI(),
            'width' => 50,
            'height' => 50,
            'style' => 'border-radius: 3px; vertical-align: middle; '.
              'margin-right: 8px;',
          )),
          phutil_tag('label', array(), array(
            phutil_tag('input', array(
              'type' => 'checkbox',
              'name' => 'remove_'.$key,
              'value' => '1',
            )),
            ' ',
            pht('Remove'),
          )),
        );
      }
      $form->appendChild(
        id(new AphrontFormFileControl())
          ->setName('mood_'.$key)
          ->setLabel($spec['name'])
          ->setCaption(phutil_tag('span', array(), array(
            $spec['description'],
            ' (', phutil_tag('tt', array(), $key), ')',
            $current ? phutil_tag('div', array('style' => 'margin-top: 4px;'),
              $current) : null,
          ))));
    }
    $form->appendChild(
      id(new AphrontFormSubmitControl())
        ->addCancelButton($done_uri)
        ->setValue(pht('Save Mood Pictures')));

    $title = pht('Edit Mood Pictures');
    $box = id(new PHUIObjectBoxView())
      ->setHeaderText($title)
      ->setFormErrors($errors)
      ->setBackground(PHUIObjectBoxView::BLUE_PROPERTY)
      ->setForm($form);

    $crumbs = $this->buildApplicationCrumbs();
    $crumbs->addTextCrumb($title);
    $crumbs->setBorder(true);

    $view = id(new PHUITwoColumnView())
      ->setHeader($this->buildProfileHeader())
      ->addClass('project-view-home')
      ->addClass('project-view-people-home')
      ->setFooter($box);

    return $this->newPage()
      ->setTitle($title)
      ->setCrumbs($crumbs)
      ->setNavigation($this->newNavigation(
        $user,
        PhabricatorPeopleProfileMenuEngine::ITEM_MANAGE))
      ->appendChild($view);
  }

}
