<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Base commune aux modèles du module Achat.
 * Les règles métier restent dans app/Services/Achat ; ces modèles servent
 * uniquement d'accès simple aux tables pour de futurs usages.
 */
abstract class BaseAchatModel extends Model
{
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $protectFields  = false;
    protected $allowedFields  = [];
}
