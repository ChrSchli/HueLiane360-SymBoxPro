<?php
declare(strict_types=1);

class HueLiane360 extends IPSModule
{
    public function Create(): void
    {
        parent::Create();
        foreach (['BridgeIP','AppKey','LightID'] as $p) $this->RegisterPropertyString($p, '');
        $this->RegisterPropertyBoolean('VerifyTLS', false);
        $this->RegisterVariableBoolean('Power', 'Ein / Aus', '~Switch', 10);
        $this->RegisterVariableInteger('Brightness', 'Helligkeit', '~Intensity.100', 20);
        $this->RegisterVariableString('GradientMode', 'Gradient-Darstellung', '', 40);
        $this->RegisterVariableString('Effect', 'Animation', '', 70);
        $this->RegisterVariableInteger('Speed', 'Geschwindigkeit (1–10)', '', 80);
        $this->RegisterVariableInteger('Turbo', 'Turbo (1,2,4,6,10)', '', 90);
        $this->RegisterVariableBoolean('Running', 'Animation läuft', '~Switch', 100);
        $this->RegisterTimer('Animation', 0, 'IPS_RequestAction($_IPS["TARGET"], "AnimationTimer", true);');
        $this->RegisterAttributeInteger('Phase', 0);
        // Bis zu zehn benannte Szenen bleiben im Modul dauerhaft gespeichert.
        $this->RegisterAttributeString('SavedScenes', '{}');
        $this->RegisterAttributeString('CustomAnimations', '{}');
        $this->RegisterAttributeBoolean('PersistentInitialized', false);
        $this->RegisterVariableString('CustomAnimationsBackup', 'Animationsdatensicherung', '', 900);
        $this->RegisterVariableString('SavedScenesBackup', 'Szenendatensicherung', '', 910);
        $this->RegisterVariableInteger('CustomSlot', 'Eigene Animation auswählen', '', 150);
        $this->RegisterVariableString('CustomTitle', 'Animationsname', '', 160);
        $this->RegisterVariableInteger('CustomStep', 'Animationsschritt (1–10)', '', 170);
        $this->RegisterVariableString('CustomTransition', 'Übergang (hart/weich)', '', 180);
        $this->RegisterVariableString('CustomPlayback', 'Wiedergabe (Endlosschleife/Einmalig)', '', 185);
        $this->RegisterVariableBoolean('CustomSaveStep', 'Animationsschritt speichern', '~Switch', 190);
        $this->RegisterVariableBoolean('CustomSave', 'Eigene Animation speichern', '~Switch', 200);
        $this->RegisterVariableBoolean('CustomDelete', 'Eigene Animation löschen', '~Switch', 210);
        $this->RegisterVariableInteger('SceneSlot', 'Szene auswählen', '', 110);
        $this->RegisterVariableString('SceneTitle', 'Szenenname', '', 120);
        $this->RegisterVariableBoolean('SceneSave', 'Szene speichern', '~Switch', 130);
        $this->RegisterVariableBoolean('SceneDelete', 'Szene löschen', '~Switch', 140);
        // Farbvariablen und Migrationsattribut müssen in Create() registriert werden.
        for ($i=1;$i<=5;$i++) {
            $this->RegisterVariableInteger('Color'.$i.'RGB', 'Farbpunkt '.$i, '~HexColor', 50+$i);
        }
        $this->RegisterVariableInteger('TotalColorRGB', 'Gesamtfarbe', '~HexColor', 60);
        $this->RegisterVariableInteger('OnColorRGB', 'Einschaltfarbe', '~HexColor', 65);
        $this->RegisterVariableInteger('ColorTemperatureKelvin', 'Gesamtfarbtemperatur (Kelvin)', '', 66);
        $this->RegisterAttributeBoolean('IntegerColorsMigrated', false);
        // Normale Farbpunktwerte sichern, solange der Editor eigene Animationsschritte lädt.
        $this->RegisterAttributeBoolean('CustomEditorActive', false);
        $this->RegisterAttributeString('NormalColorsBackup', '[]');

    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        foreach (['Power','Brightness','GradientMode','Effect','Speed','Turbo','Running'] as $ident) $this->EnableAction($ident);
        $this->EnableAction('SceneSlot');
        $this->EnableAction('SceneTitle');
        $this->EnableAction('SceneSave');
        $this->EnableAction('SceneDelete');
        foreach (['CustomSlot','CustomTitle','CustomStep','CustomTransition','CustomPlayback','CustomSaveStep','CustomSave','CustomDelete'] as $ident) $this->EnableAction($ident);
        // Bestehende Einstellungen bei Migration erhalten; nur ungueltige Werte initialisieren.
        if (!$this->ReadAttributeBoolean('PersistentInitialized')) {
            foreach (['CustomSlot'=>[1,5,1], 'CustomStep'=>[1,10,1], 'SceneSlot'=>[1,10,1], 'Brightness'=>[1,100,80], 'Speed'=>[1,10,5]] as $ident=>$range) {
                $value=$this->GetValue($ident);
                if ($value<$range[0] || $value>$range[1]) $this->SetValue($ident,$range[2]);
            }
            foreach (['CustomTitle'=>'Meine Animation','SceneTitle'=>'Meine Szene'] as $ident=>$value) {
                if ($this->GetValue($ident)==='') $this->SetValue($ident,$value);
            }
            foreach (['CustomTransition'=>['smooth','hard'], 'CustomPlayback'=>['loop','once'], 'GradientMode'=>['segmented_palette','interpolated_palette','interpolated_palette_mirrored','random_pixelated'], 'Effect'=>['rainbow','chase','pulse','solid','aurora','fire','ocean','custom'], 'Turbo'=>[1,2,4,6,10]] as $ident=>$allowed) {
                if (!in_array($this->GetValue($ident),$allowed,true)) $this->SetValue($ident,$allowed[0]);
            }
            $this->WriteAttributeBoolean('PersistentInitialized',true);
        }
        // Kein automatischer Neustart einer laufenden Animation bei ApplyChanges.
        $this->Stop();
        foreach (['CustomSaveStep','CustomSave','CustomDelete','SceneSave','SceneDelete'] as $ident) $this->SetValue($ident,false);
        foreach (['CustomAnimations','SavedScenes'] as $ident) {
            $this->RecoverStoredData($ident);
            IPS_SetHidden($this->GetIDForIdent($ident.'Backup'),true);
        }
        $this->UpdateCustomProfile();
        $this->UpdateCustomEditorProfiles();
        $this->UpdateSceneProfile();

        // Integer-Identifikatoren aus Version 3 beibehalten; keine Typänderung.
        // Die Variablen und das Migrationsattribut wurden bereits in Create() registriert.
        if (!$this->ReadAttributeBoolean('IntegerColorsMigrated')) {
            for ($i=1;$i<=5;$i++) {
                $old=$this->GetIDForIdent('Color'.$i)>0 ? $this->GetValue('Color'.$i) : '#FFFFFF';
                $this->SetValue('Color'.$i.'RGB', $this->HexToInteger($old, [0xFF0000,0xFF8800,0xFFFF00,0x00DD44,0x0066FF][$i-1]));
            }
            $this->SetValue('OnColorRGB', $this->HexToInteger($this->GetIDForIdent('OnColor')>0 ? $this->GetValue('OnColor') : '#FFFFFF', 0xFFFFFF));
            $this->WriteAttributeBoolean('IntegerColorsMigrated', true);
        }
        // Nach einem Modul-Update/Neustart keine Editorfarben als normale Effektfarben behalten.
        $this->RestoreNormalColors();
        for ($i=1;$i<=5;$i++) $this->EnableAction('Color'.$i.'RGB');
        $this->EnableAction('OnColorRGB');
        $this->EnableAction('TotalColorRGB');
        $this->EnableAction('ColorTemperatureKelvin');
        // Erst nach bestätigter Migration die alten String-Variablen löschen.
        // Integer-Variablen behalten dabei ihre IDs und Farbwerte.
        if ($this->ReadAttributeBoolean('IntegerColorsMigrated')) {
            foreach (['Color1','Color2','Color3','Color4','Color5','OnColor'] as $oldIdent) {
                $oldID=@IPS_GetObjectIDByIdent($oldIdent, $this->InstanceID);
                if ($oldID !== false && IPS_VariableExists($oldID) && IPS_GetVariable($oldID)['VariableType'] === 3) {
                    IPS_DeleteVariable($oldID);
                }
            }
        }
        if ($this->ReadPropertyString('BridgeIP')==='' || $this->ReadPropertyString('AppKey')==='' || $this->ReadPropertyString('LightID')==='') {
            $this->SetStatus(104);
        } else $this->SetStatus(102);
    }

    public function RequestAction($Ident, $Value): void
    {
        switch ($Ident) {
            case 'AnimationTimer':
                $this->Tick();
                break;
            case 'CustomSlot':
                $slot=(int)$Value;
                if ($slot<1 || $slot>5) throw new Exception('Animationsplatz 1 bis 5');
                $this->SetValue('CustomSlot',$slot);
                $this->SetValue('CustomStep',1);
                $this->LoadCustomEditor();
                break;
            case 'CustomStep':
                $step=(int)$Value;
                if ($step<1 || $step>10) throw new Exception('Animationsschritt 1 bis 10');
                $this->SetValue('CustomStep',$step);
                $this->LoadCustomEditorStep();
                break;
            case 'CustomTitle':
                $title=trim((string)$Value);
                if ($title==='' || mb_strlen($title)>60) throw new Exception('Animationsname: 1 bis 60 Zeichen');
                $this->SetValue('CustomTitle',$title);
                break;
            case 'CustomTransition':
                if (!in_array($Value,['hard','smooth'],true)) throw new Exception('Übergang: hard oder smooth');
                $this->SetValue('CustomTransition',$Value);
                break;
            case 'CustomPlayback':
                if (!in_array($Value,['loop','once'],true)) throw new Exception('Wiedergabe: loop oder once');
                $this->SetValue('CustomPlayback',$Value);
                break;
            case 'CustomSaveStep':
                if ((bool)$Value) {
                    try { $this->SaveCustomStep(); }
                    finally { $this->SetValue('CustomSaveStep',false); }
                }
                break;
            case 'CustomSave':
                if ((bool)$Value) {
                    try { $this->SaveCustomAnimation(); }
                    finally { $this->SetValue('CustomSave',false); }
                }
                break;
            case 'CustomDelete':
                if ((bool)$Value) {
                    try { $this->DeleteCustomAnimation(); }
                    finally { $this->SetValue('CustomDelete',false); }
                }
                break;
            case 'SceneSlot':
                $slot=(int)$Value;
                if ($slot<1 || $slot>10) throw new Exception('Szenenplatz muss zwischen 1 und 10 liegen');
                $scenes=$this->GetScenes();
                $this->SetValue('SceneSlot',$slot);
                if (isset($scenes[(string)$slot])) {
                    $this->LoadScene();
                } else {
                    // Freie Speicherplätze lassen sich zum Anlegen einer Szene auswählen.
                    $this->SetValue('SceneTitle','Meine Szene');
                }
                break;
            case 'SceneSave':
                if ((bool)$Value) {
                    try {
                        $this->SaveScene();
                    } finally {
                        $this->SetValue('SceneSave', false);
                    }
                }
                break;
            case 'SceneDelete':
                if ((bool)$Value) {
                    try {
                        $this->DeleteScene();
                    } finally {
                        $this->SetValue('SceneDelete', false);
                    }
                }
                break;
            case 'SceneTitle':
                $name=trim((string)$Value);
                if ($name==='' || mb_strlen($name)>60) throw new Exception('Szenenname: 1 bis 60 Zeichen');
                $this->SetValue('SceneTitle',$name);
                break;
            case 'Power':
                if ((bool)$Value) {
                    $this->Stop();
                    $this->SetValue('Power', true);
                    $this->ApplySolidColor($this->GetValue('OnColorRGB'));
                } else {
                    $this->Stop();
                    $this->Hue('PUT','/clip/v2/resource/light/'.rawurlencode($this->ReadPropertyString('LightID')),['on'=>['on'=>false]]);
                    $this->SetValue('Power', false);
                }
                break;
            case 'Running':
                if ((bool)$Value) $this->Start(); else $this->Stop();
                break;
            case 'Brightness':
                $this->SetValue($Ident,max(1,min(100,(int)$Value)));
                if (!$this->GetValue('Running') && $this->GetValue('Power')) $this->ApplyFrame();
                break;
            case 'GradientMode':
                if (!in_array($Value,['interpolated_palette','interpolated_palette_mirrored','random_pixelated','segmented_palette'],true)) throw new Exception('Unbekannter Gradient-Modus');
                $this->SetValue($Ident,$Value);
                if (!$this->GetValue('Running')) $this->ApplyFrame();
                break;
            case 'OnColorRGB':
                $this->SetValue('OnColorRGB', $this->ValidateColorInteger($Value));
                break;
            case 'TotalColorRGB':
                $color=$this->ValidateColorInteger($Value);
                $this->SetValue('TotalColorRGB',$color);
                // Eine manuell gewählte Gesamtfarbe deaktiviert die Kelvin-Vorgabe.
                $this->SetValue('ColorTemperatureKelvin',0);
                for ($i=1;$i<=5;$i++) $this->SetValue('Color'.$i.'RGB',$color);
                if (!$this->GetValue('Running') && $this->GetValue('Power')) $this->ApplyFrame();
                break;
            case 'ColorTemperatureKelvin':
                $kelvin=(int)$Value;
                if ($kelvin<2000 || $kelvin>6500) throw new Exception('Farbtemperatur muss zwischen 2000 und 6500 Kelvin liegen');
                $color=$this->KelvinToRgbInteger($kelvin);
                $this->SetValue('ColorTemperatureKelvin',$kelvin);
                $this->SetValue('TotalColorRGB',$color);
                for ($i=1;$i<=5;$i++) $this->SetValue('Color'.$i.'RGB',$color);
                if (!$this->GetValue('Running') && $this->GetValue('Power')) $this->ApplyFrame();
                break;
            case 'Effect':
                $effect=$this->NormalizeEffect((string)$Value);
                if ($effect===null) throw new Exception('Unbekannter Effekt: '.(string)$Value);
                if ($effect!=='custom') $this->RestoreNormalColors();
                $this->SetValue($Ident,$effect);break;
            case 'Speed': $this->SetValue($Ident,max(1,min(10,(int)$Value))); if ($this->GetValue('Running')) $this->SetTimerInterval('Animation',$this->Interval()); break;
            case 'Turbo':
                if (!in_array((int)$Value,[1,2,4,6,10],true)) throw new Exception('Turbo: 1,2,4,6 oder 10');
                $this->SetValue($Ident,(int)$Value);if ($this->GetValue('Running')) $this->SetTimerInterval('Animation',$this->Interval());break;
            default:
                if (!preg_match('/^Color[1-5]RGB$/', $Ident)) throw new Exception('Unbekannte Variable: '.$Ident);
                $this->SetValue($Ident, $this->ValidateColorInteger($Value));
                if (!$this->GetValue('Running')) $this->ApplyFrame();
        }
    }

    // 8.3.1: Zweite persistente Kopie als versteckte Statusvariable.
    private function StoreData(string $ident, array $data): void
    {
        $json=json_encode((object)$data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->WriteAttributeString($ident,$json);
        $this->SetValue($ident.'Backup',$json);
    }

    private function RecoverStoredData(string $ident): array
    {
        $raw=$this->ReadAttributeString($ident);
        $backupRaw=$this->GetValue($ident.'Backup');
        $data=json_decode($raw,true);
        $backup=json_decode($backupRaw,true);
        if ((!is_array($data) || $data===[]) && is_array($backup) && $backup!==[]) {
            $this->WriteAttributeString($ident,$backupRaw);
            $this->LogMessage('Datensicherung wiederhergestellt: '.$ident,KL_NOTIFY);
            return $backup;
        }
        if (!is_array($data)) {
            if (is_array($backup)) {
                $this->WriteAttributeString($ident,$backupRaw);
                return $backup;
            }
            throw new Exception('Ungueltige gespeicherte Daten: '.$ident);
        }
        if ($backupRaw!==$raw) $this->SetValue($ident.'Backup',$raw);
        return $data;
    }

    private function GetCustomAnimations(): array
    {
        return $this->RecoverStoredData('CustomAnimations');
    }

    private function UpdateCustomProfile(): void
    {
        $profile='HLI.CustomSlot.'.$this->InstanceID;
        if (!IPS_VariableProfileExists($profile)) IPS_CreateVariableProfile($profile,1);
        IPS_SetVariableProfileValues($profile,1,5,1);
        $animations=$this->GetCustomAnimations();
        for ($i=1;$i<=5;$i++) {
            $name=isset($animations[(string)$i]) ? (string)$animations[(string)$i]['name'] : '(frei)';
            IPS_SetVariableProfileAssociation($profile,$i,$i.' – '.$name,'',-1);
        }
        IPS_SetVariableCustomProfile($this->GetIDForIdent('CustomSlot'),$profile);
    }

    private function UpdateCustomEditorProfiles(): void
    {
        $stepProfile='HLI.CustomStep.'.$this->InstanceID;
        if (!IPS_VariableProfileExists($stepProfile)) IPS_CreateVariableProfile($stepProfile,1);
        IPS_SetVariableProfileValues($stepProfile,1,10,1);
        for ($i=1;$i<=10;$i++) {
            IPS_SetVariableProfileAssociation($stepProfile,$i,'Schritt '.$i,'',-1);
        }
        IPS_SetVariableCustomProfile($this->GetIDForIdent('CustomStep'),$stepProfile);

        $transitionProfile='HLI.CustomTransition.'.$this->InstanceID;
        if (!IPS_VariableProfileExists($transitionProfile)) IPS_CreateVariableProfile($transitionProfile,3);
        IPS_SetVariableProfileAssociation($transitionProfile,'hard','Hart','',-1);
        IPS_SetVariableProfileAssociation($transitionProfile,'smooth','Weich','',-1);
        IPS_SetVariableCustomProfile($this->GetIDForIdent('CustomTransition'),$transitionProfile);

        $playbackProfile='HLI.CustomPlayback.'.$this->InstanceID;
        if (!IPS_VariableProfileExists($playbackProfile)) IPS_CreateVariableProfile($playbackProfile,3);
        IPS_SetVariableProfileAssociation($playbackProfile,'loop','Endlosschleife','',-1);
        IPS_SetVariableProfileAssociation($playbackProfile,'once','Einmalig','',-1);
        IPS_SetVariableCustomProfile($this->GetIDForIdent('CustomPlayback'),$playbackProfile);
    }

    private function LoadCustomEditor(): void
    {
        $animations=$this->GetCustomAnimations();
        $a=$animations[(string)$this->GetValue('CustomSlot')] ?? null;
        $this->SetValue('CustomTitle',$a['name'] ?? 'Meine Animation');
        $this->SetValue('CustomTransition',$a['transition'] ?? 'smooth');
        $this->SetValue('CustomPlayback',$a['playback'] ?? 'loop');
        $this->LoadCustomEditorStep();
    }

    private function LoadCustomEditorStep(): void
    {
        $animations=$this->GetCustomAnimations();
        $a=$animations[(string)$this->GetValue('CustomSlot')] ?? [];
        $step=(int)$this->GetValue('CustomStep');
        if (!isset($a['steps'][(string)$step])) return;
        if (!$this->ReadAttributeBoolean('CustomEditorActive')) {
            $normalColors=[];
            for ($i=1;$i<=5;$i++) $normalColors[]=(int)$this->GetValue('Color'.$i.'RGB');
            $this->WriteAttributeString('NormalColorsBackup',json_encode($normalColors,JSON_THROW_ON_ERROR));
            $this->WriteAttributeBoolean('CustomEditorActive',true);
        }
        foreach ($a['steps'][(string)$step] as $i=>$color) {
            if ($i<5) $this->SetValue('Color'.($i+1).'RGB',$this->ValidateColorInteger($color));
        }
        if (!$this->GetValue('Running') && $this->GetValue('Power')) $this->ApplyFrame();
    }

    /**
     * Stellt die normalen fünf Farbpunktwerte nach der Bearbeitung eigener
     * Animationsschritte wieder her. Die bisherige IPSView-Editorbedienung
     * über Color1RGB bis Color5RGB bleibt dadurch erhalten.
     */
    private function RestoreNormalColors(): void
    {
        if (!$this->ReadAttributeBoolean('CustomEditorActive')) return;
        $colors=json_decode($this->ReadAttributeString('NormalColorsBackup'),true);
        if (is_array($colors) && count($colors)===5) {
            for ($i=1;$i<=5;$i++) {
                $this->SetValue('Color'.$i.'RGB',$this->ValidateColorInteger($colors[$i-1]));
            }
        }
        $this->WriteAttributeBoolean('CustomEditorActive',false);
        $this->WriteAttributeString('NormalColorsBackup','[]');
    }

    public function SaveCustomStep(): void
    {
        $animations=$this->GetCustomAnimations();
        $slot=(string)$this->GetValue('CustomSlot');
        $step=(string)$this->GetValue('CustomStep');
        $a=$animations[$slot] ?? ['name'=>'Meine Animation','transition'=>'smooth','steps'=>[]];
        $colors=[];
        for ($i=1;$i<=5;$i++) $colors[]=$this->ValidateColorInteger($this->GetValue('Color'.$i.'RGB'));
        $a['steps'][$step]=$colors;
        $a['name']=(string)$this->GetValue('CustomTitle');
        $a['transition']=(string)$this->GetValue('CustomTransition');
        $a['playback']=(string)$this->GetValue('CustomPlayback');
        $animations[$slot]=$a;
        $this->StoreData('CustomAnimations',$animations);
        $this->UpdateCustomProfile();
    }

    public function SaveCustomAnimation(): void
    {
        $animations=$this->GetCustomAnimations();
        $slot=(string)$this->GetValue('CustomSlot');
        $a=$animations[$slot] ?? ['steps'=>[]];
        if (empty($a['steps'])) throw new Exception('Bitte zuerst mindestens einen Animationsschritt speichern');
        $a['name']=(string)$this->GetValue('CustomTitle');
        $a['transition']=(string)$this->GetValue('CustomTransition');
        $a['playback']=(string)$this->GetValue('CustomPlayback');
        $animations[$slot]=$a;
        $this->StoreData('CustomAnimations',$animations);
        $this->UpdateCustomProfile();
    }

    public function DeleteCustomAnimation(): void
    {
        $animations=$this->GetCustomAnimations();
        unset($animations[(string)$this->GetValue('CustomSlot')]);
        $this->StoreData('CustomAnimations',$animations);
        $this->SetValue('CustomTitle','Meine Animation');
        $this->SetValue('CustomTransition','smooth');
        $this->SetValue('CustomPlayback','loop');
        $this->UpdateCustomProfile();
        if ($this->GetValue('Running') && $this->CurrentEffect()==='custom') $this->Stop();
    }

    private function CustomFrame(int $phase): array
    {
        $animations=$this->GetCustomAnimations();
        $a=$animations[(string)$this->GetValue('CustomSlot')] ?? null;
        if (!$a || empty($a['steps'])) throw new Exception('Keine Animationsschritte gespeichert');
        $steps=$a['steps'];
        ksort($steps,SORT_NUMERIC);
        $frames=array_values($steps);
        $count=count($frames);
        $ticks=$this->CustomTicksPerStep();
        $index=intdiv($phase,$ticks)%$count;
        $once=($a['playback'] ?? 'loop')==='once';
        $next=$once ? min($index+1,$count-1) : ($index+1)%$count;
        $fraction=$ticks>1 ? ($phase%$ticks)/$ticks : 0.0;
        $result=[];
        for ($i=0;$i<5;$i++) {
            $from=$this->IntegerToRgb((int)$frames[$index][$i]);
            $to=$this->IntegerToRgb((int)$frames[$next][$i]);
            $result[]=array_map(fn($x,$y)=>(int)round($x+($y-$x)*$fraction),$from,$to);
        }
        return $result;
    }

    private function GetScenes(): array
    {
        return $this->RecoverStoredData('SavedScenes');
    }

    private function UpdateSceneProfile(): void
    {
        $profile='HLI.SceneSlot.'.$this->InstanceID;
        if (!IPS_VariableProfileExists($profile)) IPS_CreateVariableProfile($profile, 1);
        IPS_SetVariableProfileValues($profile,1,10,1);
        $scenes=$this->GetScenes();
        for ($i=1;$i<=10;$i++) {
            $name=isset($scenes[(string)$i]) ? $scenes[(string)$i]['name'] : '(frei)';
            IPS_SetVariableProfileAssociation($profile,$i,$i.' – '.$name,'',-1);
        }
        IPS_SetVariableCustomProfile($this->GetIDForIdent('SceneSlot'),$profile);
    }

    public function SaveScene(): void
    {
        $slot=(int)$this->GetValue('SceneSlot');
        $name=trim((string)$this->GetValue('SceneTitle'));
        if ($slot<1 || $slot>10 || $name==='' || mb_strlen($name)>60) throw new Exception('Ungültiger Szenenplatz oder Name');
        $colors=[];
        for ($i=1;$i<=5;$i++) $colors[]=(int)$this->GetValue('Color'.$i.'RGB');
        $scenes=$this->GetScenes();
        $scenes[(string)$slot]=[
            'name'=>$name, 'power'=>(bool)$this->GetValue('Power'),
            'brightness'=>(int)$this->GetValue('Brightness'),
            'gradientMode'=>(string)$this->GetValue('GradientMode'),
            'colors'=>$colors, 'onColor'=>(int)$this->GetValue('OnColorRGB'),
            'effect'=>(string)$this->GetValue('Effect'),
            'speed'=>(int)$this->GetValue('Speed'), 'turbo'=>(int)$this->GetValue('Turbo'),
            'running'=>(bool)$this->GetValue('Running')
        ];
        $this->StoreData('SavedScenes',$scenes);
        $this->UpdateSceneProfile();
    }

    public function LoadScene(): void
    {
        $slot=(int)$this->GetValue('SceneSlot');
        $scenes=$this->GetScenes();
        if (!isset($scenes[(string)$slot])) throw new Exception('Auf diesem Speicherplatz ist keine Szene gespeichert');
        $scene=$scenes[(string)$slot];
        $this->Stop();
        $this->SetValue('SceneTitle',(string)$scene['name']);
        $this->SetValue('Brightness',max(1,min(100,(int)$scene['brightness'])));
        $this->SetValue('GradientMode',(string)$scene['gradientMode']);
        for ($i=1;$i<=5;$i++) $this->SetValue('Color'.$i.'RGB',$this->ValidateColorInteger($scene['colors'][$i-1]));
        $this->SetValue('OnColorRGB',$this->ValidateColorInteger($scene['onColor']));
        $this->SetValue('Effect',(string)$scene['effect']);
        $this->SetValue('Speed',max(1,min(10,(int)$scene['speed'])));
        $this->SetValue('Turbo',(int)$scene['turbo']);
        if (!(bool)$scene['power']) {
            $this->RequestAction('Power',false);
        } elseif ((bool)$scene['running']) {
            $this->Start();
        } else {
            $this->SetValue('Power',true);
            $this->ApplyFrame();
        }
    }

    public function DeleteScene(): void
    {
        $slot=(int)$this->GetValue('SceneSlot');
        $scenes=$this->GetScenes();
        if (!isset($scenes[(string)$slot])) return;
        unset($scenes[(string)$slot]);
        $this->StoreData('SavedScenes',$scenes);
        $this->SetValue('SceneTitle','Meine Szene');
        $this->UpdateSceneProfile();
    }

    public function TestConnection(): bool
    {
        try {
            $r=$this->Hue('GET','/clip/v2/resource/light/'.rawurlencode($this->ReadPropertyString('LightID')));
            if (empty($r['data'])) throw new Exception('Leuchte nicht gefunden');
            $this->SetStatus(102);
            $this->LogMessage('Hue Liane: Verbindung erfolgreich',KL_NOTIFY);
            return true;
        } catch (Throwable $e) {
            $this->SetStatus(201);
            $this->LogMessage('Hue Liane: '.$e->getMessage(),KL_ERROR);
            return false;
        }
    }

    public function Start(): void
    {
        if ($this->CurrentEffect()==='custom') {
            $animations=$this->GetCustomAnimations();
            if (empty($animations[(string)$this->GetValue('CustomSlot')]['steps'])) throw new Exception('Eigene Animation enthält keine Schritte');
        }
        $this->WriteAttributeInteger('Phase',0);
        $this->SetValue('Power',true);
        $this->SetValue('Running',true);
        $this->SetTimerInterval('Animation',$this->Interval());
        $this->Tick();
    }

    public function Stop(): void
    {
        $this->SetTimerInterval('Animation',0);
        $this->SetValue('Running',false);
    }

    public function Tick(): void
    {
        if (!$this->GetValue('Running')) return;
        $phase=$this->ReadAttributeInteger('Phase');
        // Lauflicht muss jeden der fünf Punkte nacheinander ansteuern.
        // Turbo erhöht hier ausschließlich die Geschwindigkeit über das Timerintervall,
        // nicht die Schrittweite (sonst kann Phase % 5 bei Turbo 10 stehen bleiben).
        $phaseStep = in_array($this->CurrentEffect(), ['custom','chase'], true)
            ? 1
            : max(1, (int)$this->GetValue('Turbo'));
        $this->WriteAttributeInteger('Phase', $phase + $phaseStep);
        try {
            $this->ApplyFrame($phase);
            if ($this->CurrentEffect()==='custom' && $this->CustomPlaybackFinished($phase)) {
                $this->Stop(); // final frame stays illuminated; power remains on
            }
        }
        catch (Throwable $e) {
            $this->SetTimerInterval('Animation',0);
            $this->SetValue('Running',false);
            $this->LogMessage('Animation gestoppt: '.$e->getMessage(),KL_ERROR);
        }
    }

    public function ApplyFrame(int $phase=-1): void
    {
        if ($phase<0) $phase=$this->ReadAttributeInteger('Phase');
        $n=5;
        if ($n<1 || $n>64) throw new Exception('Ungültige Kanalzahl');
        $rgb=[];$effect=$this->GetValue('Running') ? $this->CurrentEffect() : 'solid';
        $customColors=$effect==='custom' ? $this->CustomFrame($phase) : null;
        for ($i=0;$i<$n;$i++) {
            $base=$customColors!==null ? $customColors[$i] : $this->IntegerToRgb($this->GetValue('Color'.(($i%5)+1).'RGB'));
            if ($effect==='rainbow') $base=$this->HsvToRgb(fmod(($phase*8+$i*360/$n),360),1,1);
            if ($effect==='chase') {
                // Ein weißer Lichtpunkt wandert über die fünf Gradient-Segmente.
                // Die übrigen Segmente behalten ihre eingestellten Grundfarben.
                $distance=($i-($phase%$n)+$n)%$n;
                if ($distance===0) {
                    $base=[255,255,255];
                }
            }
            if ($effect==='aurora') {
                $wave=sin($phase*.13-$i*.9);
                $base=$this->HsvToRgb(135+48*$wave, .75, .48+.30*(1+sin($phase*.11+$i*.65))/2);
            }
            if ($effect==='fire') {
                $flicker=(sin($phase*.51+$i*1.73)+sin($phase*.29-$i*2.17))/2;
                $base=$this->HsvToRgb(7+24*($flicker+1)/2,1,.48+.42*($flicker+1)/2);
            }
            if ($effect==='ocean') {
                $wave=sin($phase*.12-$i*.95);
                $base=$this->HsvToRgb(185+35*($wave+1)/2,.82,.42+.34*(1+sin($phase*.10+$i*.8))/2);
            }
            if ($effect==='pulse') $base=array_map(fn($v)=>(int)round($v*(.5+.5*sin($phase*.25))),$base);
            $rgb[]=$base;
        }
        $points=[];
        foreach ($rgb as $c) $points[]=['color'=>['xy'=>$this->RgbToXy($c)]];
        $r=$this->Hue('PUT','/clip/v2/resource/light/'.rawurlencode($this->ReadPropertyString('LightID')),[
            'on'=>['on'=>true], 'dimming'=>['brightness'=>(int)$this->GetValue('Brightness')],
            // Lauflicht benötigt getrennte Zonen; andere Effekte verwenden
            // weiterhin den vom Benutzer ausgewählten Gradient-Modus.
            'gradient'=>['points'=>$points,'mode'=>$effect==='chase' ? 'segmented_palette' : $this->GetValue('GradientMode')]
        ]);
        if (!empty($r['errors'])) throw new Exception(json_encode($r['errors']));
    }

    private function ApplySolidColor(int $color): void
    {
        $xy=$this->RgbToXy($this->IntegerToRgb($color));
        $points=array_fill(0,5,['color'=>['xy'=>$xy]]);
        $r=$this->Hue('PUT','/clip/v2/resource/light/'.rawurlencode($this->ReadPropertyString('LightID')),[
            'on'=>['on'=>true],
            'dimming'=>['brightness'=>(int)$this->GetValue('Brightness')],
            'gradient'=>['points'=>$points,'mode'=>'interpolated_palette']
        ]);
        if (!empty($r['errors'])) throw new Exception(json_encode($r['errors']));
    }

    private function CustomPlaybackFinished(int $phase): bool
    {
        $animations=$this->GetCustomAnimations();
        $a=$animations[(string)$this->GetValue('CustomSlot')] ?? [];
        if (($a['playback'] ?? 'loop') !== 'once') return false;
        $count=count($a['steps'] ?? []);
        if ($count===0) return false;
        $ticks=$this->CustomTicksPerStep();
        // Smooth mode finishes at the final saved color frame, not at the
        // interpolation towards the first frame of a looping animation.
        return $phase >= ($count-1)*$ticks;
    }

    private function CustomTicksPerStep(): int
    {
        $animations=$this->GetCustomAnimations();
        $animation=$animations[(string)$this->GetValue('CustomSlot')] ?? [];
        return ($animation['transition'] ?? 'smooth')==='smooth' ? 4 : 1;
    }

    // Akzeptiert sowohl die internen Effekt-IDs als auch deutsche Anzeigenamen.
    // Intern werden alle Varianten auf eine einheitliche ID normalisiert.
    private function NormalizeEffect(string $value): ?string
    {
        $value=mb_strtolower(trim($value));
        $aliases=[
            'regenbogen'=>'rainbow', 'rainbow'=>'rainbow',
            'lauflicht'=>'chase', 'chase'=>'chase',
            'pulsieren'=>'pulse', 'puls'=>'pulse', 'pulse'=>'pulse',
            'dauerlicht'=>'solid', 'einfarbig'=>'solid', 'solid'=>'solid',
            'aurora'=>'aurora', 'feuer'=>'fire', 'fire'=>'fire',
            'ozean'=>'ocean', 'ocean'=>'ocean',
            'eigene animation'=>'custom', 'eigene_animation'=>'custom', 'custom'=>'custom'
        ];
        return $aliases[$value] ?? null;
    }

    private function CurrentEffect(): string
    {
        $effect=$this->NormalizeEffect((string)$this->GetValue('Effect'));
        return $effect ?? 'solid';
    }

    private function Interval(): int
    {
        if ($this->CurrentEffect()==='custom') {
            // Speed 1: 5 seconds per step; speed 10: approx. 0.8 seconds per step.
            // Smooth mode uses four intermediate frames; hard mode one frame.
            // The bridge is protected by a minimum 200 ms request interval.
            $stepMs=5000-(int)round(((int)$this->GetValue('Speed')-1)*4200/9);
            $ticks=$this->CustomTicksPerStep();
            return max(200,(int)round($stepMs/$ticks/max(1,(int)$this->GetValue('Turbo'))));
        }
        // Hue CLIP API is not intended for high-frame-rate streaming.
        $base=max(400,1000-(int)$this->GetValue('Speed')*55);
        return max(500,(int)round($base/max(1,(int)$this->GetValue('Turbo'))));
    }

    private function Hue(string $method,string $path,?array $payload=null): array
    {
        $host=$this->ReadPropertyString('BridgeIP');$key=$this->ReadPropertyString('AppKey');
        if (!filter_var($host,FILTER_VALIDATE_IP) || $key==='') throw new Exception('Bridge IP oder App Key fehlt/ungültig');
        $ch=curl_init('https://'.$host.$path);
        $opts=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','hue-application-key: '.$key],CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>$this->ReadPropertyBoolean('VerifyTLS'),CURLOPT_SSL_VERIFYHOST=>$this->ReadPropertyBoolean('VerifyTLS')?2:0];
        if ($payload!==null) $opts[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_THROW_ON_ERROR);
        curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$error=curl_error($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if ($raw===false || $code<200 || $code>=300) throw new Exception('Hue HTTP '.$code.' '.$error.' '.substr((string)$raw,0,500));
        $result=json_decode($raw,true);return is_array($result)?$result:[];
    }

    private function ValidateColorInteger($value): int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) throw new Exception('Ungültiger RGB-Farbwert');
        $color=(int)$value;
        if ($color<0 || $color>0xFFFFFF) throw new Exception('RGB-Farbwert außerhalb 0 bis 16777215');
        return $color;
    }
    /** Approximiert eine Farbtemperatur in Kelvin als RGB-Farbe. */
    private function KelvinToRgbInteger(int $kelvin): int
    {
        $temp=max(20.0,min(65.0,$kelvin/100.0));
        if ($temp<=66.0) {
            $red=255.0;
            $green=99.4708025861*log($temp)-161.1195681661;
            $blue=$temp<=19.0 ? 0.0 : 138.5177312231*log($temp-10.0)-305.0447927307;
        } else {
            $red=329.698727446*pow($temp-60.0,-0.1332047592);
            $green=288.1221695283*pow($temp-60.0,-0.0755148492);
            $blue=255.0;
        }
        $r=(int)round(max(0,min(255,$red)));
        $g=(int)round(max(0,min(255,$green)));
        $b=(int)round(max(0,min(255,$blue)));
        return ($r<<16)|($g<<8)|$b;
    }

    private function HexToInteger(string $hex, int $fallback): int
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/D', $hex) ? hexdec(substr($hex,1)) : $fallback;
    }
    private function IntegerToRgb(int $color): array
    {
        return [($color >> 16) & 255, ($color >> 8) & 255, $color & 255];
    }
    private function HexToRgb(string $hex): array { return [hexdec(substr($hex,1,2)),hexdec(substr($hex,3,2)),hexdec(substr($hex,5,2))]; }
    private function HsvToRgb(float $h,float $s,float $v): array
    {
        $c=$v*$s;$x=$c*(1-abs(fmod($h/60,2)-1));$m=$v-$c;
        $p=match ((int)floor($h/60)%6) {0=>[$c,$x,0],1=>[$x,$c,0],2=>[0,$c,$x],3=>[0,$x,$c],4=>[$x,0,$c],default=>[$c,0,$x]};
        return array_map(fn($v)=>(int)round(($v+$m)*255),$p);
    }
    private function RgbToXy(array $rgb): array
    {
        [$r,$g,$b]=array_map(function($v){$v=$v/255;return $v>.04045?(($v+.055)/1.055)**2.4:$v/12.92;},$rgb);
        $x=$r*.664511+$g*.154324+$b*.162028;
        $y=$r*.283881+$g*.668433+$b*.047685;
        $z=$r*.000088+$g*.07231+$b*.986039;
        $sum=$x+$y+$z;
        return ['x'=>round($sum>0?$x/$sum:.3127,4),'y'=>round($sum>0?$y/$sum:.329,4)];
    }
}
