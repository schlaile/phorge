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
    if (PhabricatorUserMood::isValidMood($mood)) {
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
            $out[$row->getUserPHID()] = $file->getBestURI();
          }
        }
      }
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
