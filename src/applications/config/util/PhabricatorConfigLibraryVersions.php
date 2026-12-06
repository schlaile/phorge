<?php

/**
 * Versions of the loaded libraries (Phorge, Arcanist, extensions), read
 * from their working copies: commit, its date, and where it branched from
 * a known upstream. Shown in the Config console and by "config.versions".
 */
final class PhabricatorConfigLibraryVersions extends Phobject {

  public static function loadVersions() {
    $specs = array(
      'phorge',
      'arcanist',
    );

    $all_libraries = PhutilBootloader::getInstance()->getAllLibraries();
    // This puts the core libraries at the top:
    $other_libraries = array_diff($all_libraries, $specs);
    $specs = array_merge($specs, $other_libraries);

    $log_futures = array();
    $remote_futures = array();

    foreach ($specs as $lib) {
      $root = dirname(phutil_get_library_root($lib));

      if (Filesystem::isPharPath($root)) {
        continue;
      }

      $log_command = csprintf(
        'git log --format=%s -n 1 --',
        '%H %ct');

      $remote_command = csprintf(
        'git remote -v');

      $log_futures[$lib] = id(new ExecFuture('%C', $log_command))
        ->setCWD($root);

      $remote_futures[$lib] = id(new ExecFuture('%C', $remote_command))
        ->setCWD($root);
    }

    $all_futures = array_merge($log_futures, $remote_futures);

    id(new FutureIterator($all_futures))
      ->resolveAll();

    // A repository may have a bunch of remotes, but we're only going to look
    // for remotes we host to try to figure out where this repository branched.
    $upstream_pattern =
      '('.
      implode('|', array(
        'we\.phorge\.it/',
        'github\.com/phorgeit/',
        'github\.com/phacility/',
        'secure\.phabricator\.com/',
      )).
      ')';

    $upstream_futures = array();
    $lib_upstreams = array();
    foreach ($specs as $lib) {
      if (!array_key_exists($lib, $remote_futures)) {
        continue;
      }
      $remote_future = $remote_futures[$lib];

      try {
        list($stdout, $err) = $remote_future->resolvex();
      } catch (CommandException $e) {
        self::logGitErrorWithPotentialTips($e, $lib);
        continue;
      }

      // These look like this, with a tab separating the first two fields:
      // remote-name     http://remote.uri/ (push)

      $upstreams = array();

      $remotes = phutil_split_lines($stdout, false);
      foreach ($remotes as $remote) {
        $remote_pattern = '/^([^\t]+)\t([^ ]+) \(([^)]+)\)\z/';
        $matches = null;
        if (!preg_match($remote_pattern, $remote, $matches)) {
          continue;
        }

        // Remote URIs are either "push" or "fetch": we only care about "fetch"
        // URIs.
        $type = $matches[3];
        if ($type != 'fetch') {
          continue;
        }

        $uri = $matches[2];
        $is_upstream = preg_match($upstream_pattern, $uri);
        if (!$is_upstream) {
          continue;
        }

        $name = $matches[1];
        $upstreams[$name] = $name;
      }

      // If we have several suitable upstreams, try to pick the one named
      // "origin", if it exists. Otherwise, just pick the first one.
      if (isset($upstreams['origin'])) {
        $upstream = $upstreams['origin'];
      } else if ($upstreams) {
        $upstream = head($upstreams);
      } else {
        $upstream = null;
      }

      if (!$upstream) {
        continue;
      }

      $lib_upstreams[$lib] = $upstream;

      $merge_base_command = csprintf(
        'git merge-base HEAD %s/master --',
        $upstream);

      $root = dirname(phutil_get_library_root($lib));

      $upstream_futures[$lib] = id(new ExecFuture('%C', $merge_base_command))
        ->setCWD($root);
    }

    if ($upstream_futures) {
      id(new FutureIterator($upstream_futures))
        ->resolveAll();
    }

    $results = array();
    foreach ($log_futures as $lib => $future) {
      try {
        list($stdout, $err) = $future->resolvex();
        list($hash, $epoch) = explode(' ', $stdout);
      } catch (CommandException $e) {
        $hash = null;
        $epoch = null;
        self::logGitErrorWithPotentialTips($e, $lib);
     }

      $result = array(
        'hash' => $hash,
        'epoch' => $epoch,
        'upstream' => null,
        'branchpoint' => null,
      );

      $upstream_future = idx($upstream_futures, $lib);
      if ($upstream_future) {
        try {
          list($stdout, $err) = $upstream_future->resolvex();
        } catch (CommandException $e) {
          self::logGitErrorWithPotentialTips($e, $lib);
          $err = true;
        }
        if (!$err) {
          $branchpoint = trim($stdout);
          if (strlen($branchpoint)) {
            // We only list a branchpoint if it differs from HEAD.
            if ($branchpoint != $hash) {
              $result['upstream'] = $lib_upstreams[$lib];
              $result['branchpoint'] = trim($stdout);
            }
          }
        }
      }

      $results[$lib] = $result;
    }

    foreach ($specs as $lib) {
      if (!array_key_exists($lib, $results)) {
        $results[$lib] = array(
          'hash' => null,
          'epoch' => null,
          'upstream' => null,
          'branchpoint' => null,
        );
      }
    }

    return $results;
  }

  /**
   * Help in better troubleshooting git errors.
   * @param CommandException $e   Exception
   * @param string           $lib Library name involved
   */
  private static function logGitErrorWithPotentialTips($e, $lib) {

    // First, detect this specific error message related to [safe] stuff.
    $expected_error_msg_part = 'detected dubious ownership in repository';
    $stderr = $e->getStderr();
    if (strpos($stderr, $expected_error_msg_part) !== false) {

      // Found! Let's show a nice resolution tip.

      // Complete path of the problematic repository.
      $lib_root = dirname(phutil_get_library_root($lib));

      phlog(pht(
        "Cannot identify the version of the %s repository because ".
        "the webserver does not trust it (more info on Task %s).\n".
        "Try this system resolution:\n".
        "sudo git config --system --add safe.directory %s",
        $lib,
        'https://we.phorge.it/T15282',
        $lib_root));
      return;
    }

    // Second, detect if .git does not exist
    // https://we.phorge.it/T16023
    $expected_error_msg_part = 'fatal: not a git repository '.
      '(or any of the parent directories): .git';
    if (strpos($stderr, $expected_error_msg_part) !== false) {
      return;
    }

    // Otherwise show a generic error message
    phlog($e);
  }

}
