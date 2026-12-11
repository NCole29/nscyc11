<?php
namespace Civi\Api4;


/**
 * Mailing Archive Utilities.
 *
 * Provided by the ArchiveMailing extension.
 *
 * @package Civi\Api4
 */
class MailingArchiveUtilities extends Generic\AbstractEntity {

  public static function getFields() {
    return new Generic\BasicGetFieldsAction(__CLASS__, __FUNCTION__, function() {
      return [];
    });
  }
}

