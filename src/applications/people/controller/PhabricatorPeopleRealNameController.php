<?php

final class PhabricatorPeopleRealNameController
  extends PhabricatorPeopleController {

  public function shouldRequireAdmin() {
    return false;
  }

  public function handleRequest(AphrontRequest $request) {
    $viewer = $this->getViewer();

    $id = $request->getURIData('id');

    $user = id(new PhabricatorPeopleQuery())
      ->setViewer($viewer)
      ->withIDs(array($id))
      ->executeOne();
    if (!$user) {
      return new Aphront404Response();
    }

    $done_uri = $this->getApplicationURI("manage/{$id}/");

    if (!$viewer->getIsAdmin()) {
      return $this->newDialog()
        ->setTitle(pht('Change Real Name'))
        ->appendParagraph(
          pht(
            'You can not change the real name of other users because you '.
            'are not an administrator. You can change your own real name '.
            'by editing your profile.'))
        ->addCancelButton($done_uri, pht('Okay'));
    }

    $validation_exception = null;
    $real_name = $user->getRealName();
    if ($request->isFormOrHisecPost()) {
      $real_name = $request->getStr('realName');
      $xactions = array();

      $xactions[] = id(new PhabricatorUserTransaction())
        ->setTransactionType(
          PhabricatorUserRealNameTransaction::TRANSACTIONTYPE)
        ->setNewValue($real_name);

      $editor = id(new PhabricatorUserTransactionEditor())
        ->setActor($viewer)
        ->setContentSourceFromRequest($request)
        ->setCancelURI($done_uri)
        ->setContinueOnNoEffect(true)
        ->setContinueOnMissingFields(true);

      try {
        $editor->applyTransactions($user, $xactions);
        return id(new AphrontRedirectResponse())->setURI($done_uri);
      } catch (PhabricatorApplicationTransactionValidationException $ex) {
        $validation_exception = $ex;
      }
    }

    $form = id(new AphrontFormView())
      ->appendChild(
        id(new AphrontFormStaticControl())
          ->setLabel(pht('Username'))
          ->setValue($user->getUsername()))
      ->appendChild(
        id(new AphrontFormStaticControl())
          ->setLabel(pht('Old Real Name'))
          ->setValue($user->getRealName()))
      ->appendChild(
        id(new AphrontFormTextControl())
          ->setLabel(pht('New Real Name'))
          ->setValue($real_name)
          ->setName('realName'));

    return $this->newDialog()
      ->setTitle(pht('Change Real Name'))
      ->setValidationException($validation_exception)
      ->appendParagraph(
        pht(
          'Use this to correct the real name of a user, for example after a '.
          'typo when the account was created. The change is recorded in the '.
          'account history.'))
      ->appendForm($form)
      ->addSubmitButton(pht('Change Real Name'))
      ->addCancelButton($done_uri);
  }

}
