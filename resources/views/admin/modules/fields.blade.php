<div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead>
            <tr>
                <th scope="col">Module</th>
                @if($isBusiness)<th scope="col">Effective access</th>@endif
                <th scope="col">{{ $isBusiness ? 'Override' : 'Plan access' }}</th>
                <th scope="col">Limit</th>
            </tr>
        </thead>
        <tbody>
            @foreach($registry as $key => $module)
                @php
                    $setting = $settings[$key] ?? null;
                    $mode = old("modules.$key.mode", $setting ? ($setting['enabled'] ? 'allow' : 'deny') : 'inherit');
                    $limit = old("modules.$key.limit", $setting['limit'] ?? null);
                @endphp
                <tr>
                    <th scope="row" class="fw-normal">
                        <div class="fw-semibold">{{ $module['name'] }}</div>
                        @if(!$module['available'])<span class="badge text-bg-secondary">Planned</span>@endif
                        @if($key === 'website_cms')<div class="small text-secondary">Existing CMS policies apply</div>@endif
                    </th>
                    @if($isBusiness)
                        @php($effective = $effectiveModules[$key])
                        <td>
                            <span class="badge {{ $effective['enabled'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $effective['enabled'] ? 'Enabled' : 'Off' }}</span>
                            <div class="small text-secondary">{{ $effective['source'] }}@if($effective['limit'] !== null) · {{ $effective['limit'] }} {{ str('record')->plural($effective['limit']) }} @endif</div>
                        </td>
                    @endif
                    <td>
                        @if($module['available'])
                            <label class="visually-hidden" for="mode_{{ $key }}">{{ $module['name'] }} access</label>
                            <select class="form-select form-select-sm @error("modules.$key.mode") is-invalid @enderror" id="mode_{{ $key }}" name="modules[{{ $key }}][mode]">
                                <option value="inherit" @selected($mode === 'inherit')>{{ $isBusiness ? 'Inherit' : 'Excluded' }}</option>
                                <option value="allow" @selected($mode === 'allow')>{{ $isBusiness ? 'Grant' : 'Included' }}</option>
                                @if($isBusiness)<option value="deny" @selected($mode === 'deny')>Disable</option>@endif
                            </select>
                        @else
                            <span class="text-secondary">Unavailable</span>
                        @endif
                        @error("modules.$key.mode") <div class="text-danger small" role="alert">{{ $message }}</div> @enderror
                    </td>
                    <td>
                        @if($module['available'] && isset($module['limit']))
                            <label class="visually-hidden" for="limit_{{ $key }}">{{ $module['limit'] }} limit</label>
                            <input class="form-control form-control-sm" id="limit_{{ $key }}" name="modules[{{ $key }}][limit]" type="number" min="0" max="2147483647" value="{{ is_scalar($limit) ? $limit : '' }}" placeholder="Unlimited">
                        @else
                            <span class="text-secondary">—</span>
                        @endif
                        @error("modules.$key.limit") <div class="text-danger small" role="alert">{{ $message }}</div> @enderror
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
