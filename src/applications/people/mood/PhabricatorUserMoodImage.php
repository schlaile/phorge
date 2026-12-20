<?php

/**
 * The picture of a user for one mood (see PhabricatorUserMood).
 */
final class PhabricatorUserMoodImage extends PhabricatorUserDAO {

  protected $userPHID;
  protected $mood;
  protected $filePHID;

  protected function getConfiguration() {
    return array(
      self::CONFIG_COLUMN_SCHEMA => array(
        'mood' => 'text32',
      ),
      self::CONFIG_KEY_SCHEMA => array(
        'key_user' => array(
          'columns' => array('userPHID', 'mood'),
          'unique' => true,
        ),
      ),
    ) + parent::getConfiguration();
  }

  public function getTableName() {
    return 'user_moodimage';
  }

  /**
   * Picture files of the users for a mood; users without a picture for it
   * are missing from the result.
   *
   * @param PhabricatorUser $viewer Who looks.
   * @param list<string> $user_phids Users.
   * @param string $mood A key of PhabricatorUserMood.
   * @return map<string, PhabricatorFile> User PHID => picture file.
   */
  public static function loadImageFiles(
    PhabricatorUser $viewer,
    array $user_phids,
    $mood) {

    $out = array();
    if (!$user_phids || !PhabricatorUserMood::isValidMood($mood)) {
      return $out;
    }
    $rows = id(new self())->loadAllWhere(
      'userPHID IN (%Ls) AND mood = %s',
      $user_phids,
      $mood);
    if ($rows) {
      $files = id(new PhabricatorFileQuery())
        ->setViewer($viewer)
        ->withPHIDs(mpull($rows, 'getFilePHID'))
        ->execute();
      $files = mpull($files, null, 'getPHID');
      foreach ($rows as $row) {
        $file = idx($files, $row->getFilePHID());
        if ($file) {
          $out[$row->getUserPHID()] = $file;
        }
      }
    }
    return $out;
  }

  /**
   * All mood pictures of one user, in the order of PhabricatorUserMood.
   *
   * @param PhabricatorUser $viewer Who looks.
   * @param string $user_phid User.
   * @return map<string, PhabricatorFile> Mood key => picture file.
   */
  public static function loadUserImageFiles(
    PhabricatorUser $viewer,
    $user_phid) {

    $rows = id(new self())->loadAllWhere(
      'userPHID = %s',
      $user_phid);
    if (!$rows) {
      return array();
    }
    $files = id(new PhabricatorFileQuery())
      ->setViewer($viewer)
      ->withPHIDs(mpull($rows, 'getFilePHID'))
      ->execute();
    $files = mpull($files, null, 'getPHID');
    $by_mood = array();
    foreach ($rows as $row) {
      $file = idx($files, $row->getFilePHID());
      if ($file) {
        $by_mood[$row->getMood()] = $file;
      }
    }
    $out = array();
    foreach (PhabricatorUserMood::getMoods() as $mood => $spec) {
      if (isset($by_mood[$mood])) {
        $out[$mood] = $by_mood[$mood];
      }
    }
    return $out;
  }

  /**
   * Picture URIs of the users for a mood; users without one get their
   * profile picture.
   *
   * @param PhabricatorUser $viewer Who looks.
   * @param list<string> $user_phids Users.
   * @param string $mood A key of PhabricatorUserMood.
   * @return map<string, string> User PHID => picture URI.
   */
  public static function loadImageURIs(
    PhabricatorUser $viewer,
    array $user_phids,
    $mood) {
    $out = array();
    if (!$user_phids) {
      return $out;
    }
    $files = self::loadImageFiles($viewer, $user_phids, $mood);
    foreach ($files as $user_phid => $file) {
      $out[$user_phid] = $file->getBestURI();
    }
    $missing = array_diff($user_phids, array_keys($out));
    if ($missing) {
      $handles = $viewer->loadHandles($missing);
      foreach ($missing as $phid) {
        $out[$phid] = $handles[$phid]->getImageURI();
      }
    }
    return $out;
  }

}
