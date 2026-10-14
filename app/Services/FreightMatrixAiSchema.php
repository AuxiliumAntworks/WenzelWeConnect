<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;

/** Validate the provider contract again, including injected test transports. */
final class FreightMatrixAiSchema
{
    public static function definition(): array
    {
        // Keep the required contract in the deployable PHP class, not a separate upload.
        return json_decode(<<<'JSON'
{
  "type": "object",
  "additionalProperties": false,
  "required": [
    "status",
    "abort_reasons",
    "orientation",
    "matrix_type",
    "source_price_meaning",
    "price_unit",
    "currency",
    "table_range",
    "zones",
    "tiers",
    "prices",
    "unassigned_numeric_cells",
    "notes"
  ],
  "properties": {
    "status": {
      "type": "string",
      "enum": [
        "ok",
        "abort"
      ]
    },
    "abort_reasons": {
      "type": "array",
      "items": {
        "type": "string"
      }
    },
    "orientation": {
      "type": [
        "string",
        "null"
      ],
      "enum": [
        "zones_as_columns",
        "zones_as_rows",
        "zone_blocks",
        "countries_as_rows",
        "destinations_as_rows",
        null
      ]
    },
    "matrix_type": {
      "type": [
        "string",
        "null"
      ],
      "enum": [
        "pallet_quantity",
        "pallet_tier_up_to",
        "loading_meter",
        "weight_up_to_shipment",
        "pallet_weight_unit",
        "parcel_weight",
        "parcel_countries",
        "single_unit_price",
        "destination_quantity",
        null
      ]
    },
    "source_price_meaning": {
      "type": "string",
      "enum": [
        "per_unit",
        "per_shipment",
        "per_package",
        "per_100kg",
        "unclear"
      ]
    },
    "price_unit": {
      "type": "string",
      "enum": [
        "absolute",
        "per_100kg"
      ]
    },
    "currency": {
      "type": [
        "string",
        "null"
      ]
    },
    "table_range": {
      "type": "object",
      "additionalProperties": false,
      "required": [
        "first_row",
        "last_row",
        "first_col",
        "last_col"
      ],
      "properties": {
        "first_row": {
          "type": "integer"
        },
        "last_row": {
          "type": "integer"
        },
        "first_col": {
          "type": "integer"
        },
        "last_col": {
          "type": "integer"
        }
      }
    },
    "zones": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "zone_number",
          "zone_number_source",
          "header_cell",
          "geography",
          "geo_cells",
          "special"
        ],
        "properties": {
          "zone_number": {
            "type": "integer"
          },
          "zone_number_source": {
            "type": "string",
            "enum": [
              "source",
              "sequence"
            ]
          },
          "header_cell": {
            "$ref": "#/$defs/cell"
          },
          "geography": {
            "type": "string",
            "enum": [
              "postal",
              "region",
              "country",
              "destination",
              "none"
            ]
          },
          "geo_cells": {
            "type": "array",
            "items": {
              "$ref": "#/$defs/cell"
            }
          },
          "special": {
            "type": [
              "string",
              "null"
            ],
            "enum": [
              "collection",
              "island_surcharge",
              null
            ]
          }
        }
      }
    },
    "tiers": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "tier_index",
          "kind",
          "label_cell",
          "quantity",
          "weight_from_kg",
          "weight_to_kg",
          "loading_meter"
        ],
        "properties": {
          "tier_index": {
            "type": "integer"
          },
          "kind": {
            "type": "string",
            "enum": [
              "quantity",
              "quantity_from",
              "quantity_up_to",
              "full_load",
              "loading_meter",
              "weight_up_to",
              "weight_range",
              "additional_per_100kg",
              "single",
              "collection_weight_up_to"
            ]
          },
          "label_cell": {
            "anyOf": [
              {
                "$ref": "#/$defs/cell"
              },
              {
                "type": "null"
              }
            ]
          },
          "quantity": {
            "type": [
              "integer",
              "null"
            ]
          },
          "weight_from_kg": {
            "type": [
              "number",
              "null"
            ]
          },
          "weight_to_kg": {
            "type": [
              "number",
              "null"
            ]
          },
          "loading_meter": {
            "type": [
              "number",
              "null"
            ]
          }
        }
      }
    },
    "prices": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "tier_index",
          "zone_number",
          "cell",
          "state",
          "value",
          "ambiguous_number"
        ],
        "properties": {
          "tier_index": {
            "type": "integer"
          },
          "zone_number": {
            "type": "integer"
          },
          "cell": {
            "anyOf": [
              {
                "$ref": "#/$defs/cell"
              },
              {
                "type": "null"
              }
            ]
          },
          "state": {
            "type": "string",
            "enum": [
              "price",
              "empty",
              "dash",
              "on_request",
              "other"
            ]
          },
          "value": {
            "type": [
              "number",
              "null"
            ]
          },
          "ambiguous_number": {
            "type": "boolean"
          }
        }
      }
    },
    "unassigned_numeric_cells": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "cell",
          "reason"
        ],
        "properties": {
          "cell": {
            "$ref": "#/$defs/cell"
          },
          "reason": {
            "type": "string"
          }
        }
      }
    },
    "notes": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": [
          "kind",
          "cell",
          "text"
        ],
        "properties": {
          "kind": {
            "type": "string",
            "enum": [
              "title",
              "surcharge",
              "footnote",
              "validity",
              "dimension",
              "ignored"
            ]
          },
          "cell": {
            "anyOf": [
              {
                "$ref": "#/$defs/cell"
              },
              {
                "type": "null"
              }
            ]
          },
          "text": {
            "type": "string"
          }
        }
      }
    }
  },
  "$defs": {
    "cell": {
      "type": "object",
      "additionalProperties": false,
      "required": [
        "r",
        "c",
        "t"
      ],
      "properties": {
        "r": {
          "type": "integer"
        },
        "c": {
          "type": "integer"
        },
        "t": {
          "type": "string"
        }
      }
    }
  }
}
JSON, true, 64, JSON_THROW_ON_ERROR);
    }
    /** Image reading is deliberately independent of matrix types and price semantics. */
    public static function transcriptionDefinition(): array
    {
        return ['type'=>'object', 'additionalProperties'=>false,
            'required'=>['source_grid','source_image_complete','read_errors'],
            'properties'=>[
                'source_grid'=>['type'=>'array', 'items'=>[
                    'type'=>'object', 'additionalProperties'=>false, 'required'=>['r','c','t'],
                    'properties'=>['r'=>['type'=>'integer'], 'c'=>['type'=>'integer'], 't'=>['type'=>'string']],
                ]],
                'source_image_complete'=>['type'=>'boolean'],
                'read_errors'=>['type'=>'array', 'items'=>['type'=>'string']],
            ],
        ];
    }

    public static function imageDefinition(): array
    {
        $schema = self::definition();
        $schema['required'][] = 'source_grid';
        $schema['required'][] = 'source_image_complete';
        $schema['properties']['source_grid'] = ['type'=>'array', 'items'=>[
            'type'=>'object', 'additionalProperties'=>false, 'required'=>['r','c','t'],
            'properties'=>['r'=>['type'=>'integer'], 'c'=>['type'=>'integer'], 't'=>['type'=>'string']],
        ]];
        $schema['properties']['source_image_complete'] = ['type'=>'boolean'];
        // Generate the stable image grid before references into that grid.
        $schema['properties'] = ['source_grid'=>$schema['properties']['source_grid'], 'source_image_complete'=>$schema['properties']['source_image_complete']] + $schema['properties'];
        $schema['required'] = array_keys($schema['properties']);
        return $schema;
    }

    public static function check(mixed $value, ?array $schema = null, ?array $root = null): void
    {
        $schema ??= self::definition(); $root ??= $schema;
        if (isset($schema['$ref'])) { self::check($value, $root['$defs'][basename($schema['$ref'])], $root); return; }
        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $variant) { try { self::check($value, $variant, $root); return; } catch (RuntimeException) {} }
            self::invalid();
        }
        $types = (array)($schema['type'] ?? []);
        $valid = false;
        foreach ($types as $type) $valid = $valid || match($type) {
            'null'=>$value === null, 'string'=>is_string($value) && mb_check_encoding($value,'UTF-8') && strlen($value)<=1048576,
            'integer'=>is_int($value), 'number'=>(is_int($value)||is_float($value)) && is_finite((float)$value),
            'boolean'=>is_bool($value), 'array'=>is_array($value) && array_is_list($value), 'object'=>is_array($value), default=>false,
        };
        if (!$valid || (isset($schema['enum']) && !in_array($value,$schema['enum'],true))) self::invalid();
        if ($value === null) return;
        if (($schema['type'] ?? '') === 'object') {
            if (array_diff($schema['required'],array_keys($value)) || array_diff(array_keys($value),array_keys($schema['properties']))) self::invalid();
            foreach ($value as $key=>$item) self::check($item,$schema['properties'][$key],$root);
        } elseif (($schema['type'] ?? '') === 'array') {
            if (count($value)>10000) self::invalid();
            foreach ($value as $item) self::check($item,$schema['items'],$root);
        }
    }
    private static function invalid(): never { throw new RuntimeException('Die KI-Antwort entspricht nicht dem vollständigen Importformat.',502); }
}
