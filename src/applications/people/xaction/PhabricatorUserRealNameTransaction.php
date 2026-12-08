<?php

/**
 * Lets an administrator correct the real name of another user.
 *
 * Users edit their own real name through the profile editor, which is
 * governed by the "user:realname" custom field. Other users' profiles can not
 * be edited by anyone, so without this transaction a typo made while creating
 * an account could only be fixed by the user themselves.
 */
final class PhabricatorUserRealNameTransaction
  extends PhabricatorUserTransactionType {

  const TRANSACTIONTYPE = 'user.realname';

  public function generateOldValue($object) {
    return $object->getRealName();
  }

  public function generateNewValue($object, $value) {
    return trim((string)$value);
  }

  public function applyInternalEffects($object, $value) {
    $object->setRealName($value);
  }

  public function getTitle() {
    return pht(
      '%s changed the real name of this user from %s to %s.',
      $this->renderAuthor(),
      $this->renderOldValue(),
      $this->renderNewValue());
  }

  public function getTitleForFeed() {
    return pht(
      '%s changed the real name of %s from %s to %s.',
      $this->renderAuthor(),
      $this->renderObject(),
      $this->renderOldValue(),
      $this->renderNewValue());
  }

  public function validateTransactions($object, array $xactions) {
    $actor = $this->getActor();
    $errors = array();

    $max_length = $object->getColumnMaximumByteLength('realName');
    $require_real_name = PhabricatorEnv::getEnvConfig('user.require-real-name');

    foreach ($xactions as $xaction) {
      $new = $xaction->getNewValue();
      $old = $xaction->getOldValue();

      if ($old === $new) {
        continue;
      }

      if (!$actor->getIsAdmin()) {
        $errors[] = $this->newInvalidError(
          pht('You must be an administrator to change the real name of '.
            'users.'),
          $xaction);
        continue;
      }

      if (!phutil_nonempty_string($new)) {
        if ($require_real_name) {
          $errors[] = $this->newRequiredError(
            pht('Real name is required.'),
            $xaction);
        }
      } else if (strlen($new) > $max_length) {
        $errors[] = $this->newInvalidError(
          pht(
            'The real name can be no longer than %s characters.',
            new PhutilNumber($max_length)),
          $xaction);
      }
    }

    return $errors;
  }

  public function getRequiredCapabilities(
    $object,
    PhabricatorApplicationTransaction $xaction) {

    // Like renames, this is an administrative edit of another user and is
    // permitted by validateTransactions(), not by the user's edit policy.

    return null;
  }

  public function shouldTryMFA(
    $object,
    PhabricatorApplicationTransaction $xaction) {

    return true;
  }

}
