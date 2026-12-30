<?php

namespace Ragnos\Models\Fields;

use CodeIgniter\HTTP\IncomingRequest;

abstract class RField
{
    protected string $fieldname;
    protected ?string $label = null;
    protected ?string $rules = null;
    protected mixed $value = null;
    protected string $type = 'text';
    protected ?string $query = null;
    protected array $options = [];
    protected mixed $default = null;
    protected ?string $placeholder = null;
    protected ?string $tab = null;
    protected ?bool $report = null;

    public function __construct(string $fieldname)
    {
        $this->fieldname = $fieldname;
    }

    // Métodos básicos
    public function getFieldName(): string
    {
        return $this->fieldname;
    }

    public function getTab(): ?string
    {
        return $this->tab;
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
    }

    /** Opción 'report' de addField(): ¿aparece en el reporte avanzado? null = lo decide el tipo. */
    public function getReport(): ?bool
    {
        return $this->report;
    }

    public function setReport(?bool $report): void
    {
        $this->report = $report;
    }

    public function getFieldToShow()
    {
        return $this->fieldname;
    }


    public function setFieldName(string $fieldname): void
    {
        $this->fieldname = $fieldname;
    }

    public function getLabel(): string
    {
        return $this->label ?? $this->fieldname;
    }

    public function setLabel(string $label): void
    {
        $this->label = $label;
    }

    public function getRules(): ?string
    {
        return $this->rules;
    }

    public function setRules(string $rules): void
    {
        $this->rules = $rules;
    }

    public function getValue(): mixed
    {
        return $this->value ?? $this->default;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string|RFieldType $type): void
    {
        if ($type instanceof RFieldType) {
            $this->type = $type->fieldType();
        } else {
            $this->type = trim($type);
        }
    }

    public function getFieldTypeEnum(): RFieldType
    {
        return RFieldType::fromOrDefault($this->type);
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function setDefault(mixed $default): void
    {
        $this->default = $default;
    }

    public function getPlaceHolder(): ?string
    {
        return $this->placeholder;
    }

    public function setPlaceHolder(string $placeholder): void
    {
        $this->placeholder = $placeholder;
    }

    public function getQuery(): ?string
    {
        // `identificadores` con acentos graves funcionan también en PostgreSQL.
        return $this->query === null || $this->query === ''
            ? $this->query
            : \Ragnos\Database\PortableSql::translate($this->query);
    }

    public function setQuery(string $query): void
    {
        $this->query = $query;
    }

    // Carga de propiedades desde un array
    public function loadFromArray(array $array): void
    {
        $properties = ['label', 'value', 'rules', 'type', 'options', 'default', 'query', 'placeholder', 'tab', 'report'];
        foreach ($properties as $prop) {
            $method = "set" . ucfirst($prop);
            if (array_key_exists($prop, $array) && method_exists($this, $method)) {
                $this->{$method}($array[$prop]);
            }
        }
    }

    // Cargar valores por defecto
    public function setDefaults(): void
    {
        $this->label       = $this->label ?? $this->getFieldName();
        $this->rules       = $this->rules ?? '';
        $this->value       = $this->value ?? '';
        $this->type        = $this->type ?? 'text';
        $this->options     = $this->options ?? [];
        $this->default     = $this->default ?? null;
        $this->placeholder = $this->placeholder ?? '';
    }

    // Atributos extra para controles HTML
    protected function extraAttributesForControl(): string
    {
        $rules      = explode('|', $this->rules ?? '');
        $attributes = [];

        $map = [
            'required' => 'required',
            'readonly' => 'readonly',
            'disabled' => 'disabled readonly',
            'money'    => 'money'
        ];

        foreach ($map as $rule => $attribute) {
            if (in_array($rule, $rules)) {
                $attributes[] = $attribute;
            }
        }

        return implode(' ', $attributes);
    }

    public function isRequired(): bool
    {
        $rules = explode('|', $this->rules ?? '');
        return in_array('required', $rules);
    }

    // Cargar las variables del campo en un array
    public function loadVars(): array
    {
        $value = $this->getValue();
        // Un campo password nunca lleva al navegador lo guardado (normalmente
        // un hash): en edición aparece vacío y, si se deja así, no se cambia.
        // En un registro nuevo conserva su valor por defecto.
        if ($this->getType() === 'password' && $value !== $this->getDefault()) {
            $value = '';
        }

        return [
            'name'             => $this->getFieldName(),
            'value'            => $value,
            'label'            => $this->getLabel(),
            'type'             => $this->getType(),
            'default'          => $this->getDefault(),
            'options'          => $this->getOptions(),
            'placeholder'      => $this->getPlaceHolder(),
            'extra_attributes' => $this->extraAttributesForControl(),
        ];
    }

    // Construcción del control HTML
    public function constructControl(): string
    {
        $data     = $this->loadVars();
        $viewPath = ROOTPATH . 'src/Views/rfield/' . $this->type . 'field.php';

        if (file_exists($viewPath)) {
            return view('Ragnos\Views\rfield\\' . $this->type . 'field', $data);
        }

        return view('Ragnos\Views\rfield\simpletextfield', $data);
    }

    // Obtener datos del input
    public function getDataFromInput(IncomingRequest $request): mixed
    {
        return getInputValue($this->getFieldName());
    }

    /**
     * Indica si la petición menciona el campo: su valor nuevo o el anterior
     * (Ragnos_value_ant_<campo>, que el formulario web envía siempre).
     */
    public function isInRequest(): bool
    {
        // Un password vacío en una edición significa "no cambiarlo".
        if ($this->getType() === 'password' && (string) getInputValue($this->getFieldName()) === '') {
            return false;
        }

        return getInputValue($this->getFieldName()) !== null
            || getInputValue('Ragnos_value_ant_' . $this->getFieldName()) !== null;
    }

    // Verificar si el campo ha cambiado
    public function hasChanged(): bool
    {
        $new = newValue($this->getFieldName());
        $old = oldValue($this->getFieldName());

        // El mismo importe con otro formato ("1500" y "1500.00") no es un cambio.
        if (is_numeric($new) && is_numeric($old) && (float) $new === (float) $old
            && in_array('money', explode('|', (string) $this->getRules()), true)) {
            return false;
        }

        return $new !== $old;
    }
}
