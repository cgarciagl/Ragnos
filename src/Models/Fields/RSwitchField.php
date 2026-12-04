<?php

namespace Ragnos\Models\Fields;

use Ragnos\Models\Fields\RField;

class RSwitchField extends RField
{
    protected string $type = 'switch';
    protected mixed $onValue = '1';
    protected mixed $offValue = '0';

    public function getOnValue()
    {
        return $this->onValue;
    }

    public function setOnValue($value)
    {
        $this->onValue = $value;
    }

    public function getOffValue()
    {
        return $this->offValue;
    }

    public function setOffValue($value)
    {
        $this->offValue = $value;
    }

    /**
     * Traduce el valor leído de la base al onValue/offValue del campo.
     *
     * En PostgreSQL una columna boolean nativa llega a PHP como 't'/'f'
     * (y como true/false en otros drivers). Sin esta traducción el switch
     * salía siempre apagado, la grilla mostraba ❌ y cada guardado contaba
     * como cambio. Cualquier otro valor se devuelve igual.
     */
    public function normalizeValue(mixed $value): mixed
    {
        if ($value === null || $value === $this->onValue || $value === $this->offValue) {
            return $value;
        }
        if ($value === true || $value === 't') {
            return $this->onValue;
        }
        if ($value === false || $value === 'f') {
            return $this->offValue;
        }
        return $value;
    }

    public function loadFromArray(array $array): void
    {
        parent::loadFromArray($array);
        if (isset($array['onValue'])) {
            $this->setOnValue($array['onValue']);
        }
        if (isset($array['offValue'])) {
            $this->setOffValue($array['offValue']);
        }
    }

    public function loadVars(): array
    {
        $vars             = parent::loadVars();
        $vars['onValue']  = $this->getOnValue();
        $vars['offValue'] = $this->getOffValue();
        return $vars;
    }
}
