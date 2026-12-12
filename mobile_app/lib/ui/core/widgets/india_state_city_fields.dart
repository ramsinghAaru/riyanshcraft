import 'package:flutter/material.dart';

import '../../../config/india_locations.dart';

const String _otherCityKey = '__OTHER_CITY__';

class IndiaStateCityFields extends StatefulWidget {
  const IndiaStateCityFields({
    super.key,
    required this.stateValue,
    required this.cityValue,
    required this.onStateChanged,
    required this.onCityChanged,
    this.requiredFields = false,
  });

  final String stateValue;
  final String cityValue;
  final ValueChanged<String> onStateChanged;
  final ValueChanged<String> onCityChanged;
  final bool requiredFields;

  @override
  State<IndiaStateCityFields> createState() => _IndiaStateCityFieldsState();
}

class _IndiaStateCityFieldsState extends State<IndiaStateCityFields> {
  bool _manualCityMode = false;
  late TextEditingController _manualCityCtrl;

  @override
  void initState() {
    super.initState();
    _manualCityCtrl = TextEditingController(text: widget.cityValue);
  }

  @override
  void didUpdateWidget(covariant IndiaStateCityFields oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.cityValue != widget.cityValue && _manualCityCtrl.text != widget.cityValue) {
      _manualCityCtrl.text = widget.cityValue;
    }
  }

  @override
  void dispose() {
    _manualCityCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final normalizedState = IndiaLocations.normalizeState(widget.stateValue);
    final stateOptions = <String>[
      ...IndiaLocations.states,
      if (normalizedState.isNotEmpty && !IndiaLocations.states.contains(normalizedState)) normalizedState,
    ];
    final cityOptions = IndiaLocations.citiesForState(normalizedState, widget.cityValue);
    final trimmedCity = widget.cityValue.trim();
    final matchedCity = trimmedCity.isEmpty
        ? null
        : cityOptions.where((c) => c.toLowerCase() == trimmedCity.toLowerCase()).firstOrNull;

    final star = widget.requiredFields ? ' *' : '';

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        DropdownButtonFormField<String>(
          value: normalizedState.isEmpty ? null : normalizedState,
          isExpanded: true,
          decoration: InputDecoration(
            labelText: 'State (${IndiaLocations.defaultCountry})$star',
          ),
          hint: const Text('Select Indian State'),
          items: stateOptions
              .map((st) => DropdownMenuItem<String>(
                    value: st,
                    child: Text(st, overflow: TextOverflow.ellipsis),
                  ))
              .toList(),
          onChanged: (val) {
            final nextState = val ?? '';
            setState(() => _manualCityMode = false);
            widget.onStateChanged(nextState);
            final nextList = IndiaLocations.citiesForState(nextState);
            if (!nextList.any((c) => c.toLowerCase() == trimmedCity.toLowerCase())) {
              widget.onCityChanged('');
            }
          },
        ),
        const SizedBox(height: 10),
        if (!_manualCityMode)
          DropdownButtonFormField<String>(
            value: matchedCity,
            isExpanded: true,
            decoration: InputDecoration(
              labelText: 'City$star',
            ),
            hint: Text(
              normalizedState.isEmpty ? 'Select State First' : 'Select City in $normalizedState',
            ),
            items: normalizedState.isEmpty
                ? const []
                : [
                    ...cityOptions.map((c) => DropdownMenuItem<String>(
                          value: c,
                          child: Text(c, overflow: TextOverflow.ellipsis),
                        )),
                    const DropdownMenuItem<String>(
                      value: _otherCityKey,
                      child: Text('Other City (Type Manually)'),
                    ),
                  ],
            onChanged: normalizedState.isEmpty
                ? null
                : (val) {
                    if (val == _otherCityKey) {
                      setState(() {
                        _manualCityMode = true;
                        _manualCityCtrl.text = '';
                      });
                      widget.onCityChanged('');
                    } else {
                      widget.onCityChanged(val ?? '');
                    }
                  },
          )
        else
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _manualCityCtrl,
                  decoration: InputDecoration(
                    labelText: 'City in ${normalizedState.isEmpty ? IndiaLocations.defaultCountry : normalizedState}$star',
                  ),
                  onChanged: widget.onCityChanged,
                ),
              ),
              const SizedBox(width: 6),
              TextButton(
                onPressed: () {
                  setState(() => _manualCityMode = false);
                  widget.onCityChanged('');
                },
                child: const Text('List'),
              ),
            ],
          ),
      ],
    );
  }
}
