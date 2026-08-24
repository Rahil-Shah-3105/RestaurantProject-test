<?php
/*******************************************************************************
* Utility to generate font definition files                                    *
*                                                                              *
* Version: 1.31                                                                *
* Date:    2019-12-07                                                          *
* Author:  Olivier PLATHEY                                                     *
*******************************************************************************/

require('ttfparser.php');

function Message($txt, $severity='')
{
	error_log(sprintf('>>> Entering Message($txt=%s,$severity=%s)', is_scalar($txt) ? $txt : gettype($txt), is_scalar($severity) ? $severity : gettype($severity)));
	if(PHP_SAPI=='cli')
	{
		if($severity)
			echo "$severity: ";
		echo "$txt\n";
	}
	else
	{
		if($severity)
			echo "<b>$severity</b>: ";
		echo "$txt<br>";
	}
	error_log(sprintf('<<< Exiting Message($txt=%s,$severity=%s)', is_scalar($txt) ? $txt : gettype($txt), is_scalar($severity) ? $severity : gettype($severity)));
}

function Notice($txt)
{
	error_log(sprintf('>>> Entering Notice($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
	Message($txt, 'Notice');
	error_log(sprintf('<<< Exiting Notice($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
}

function Warning($txt)
{
	error_log(sprintf('>>> Entering Warning($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
	Message($txt, 'Warning');
	error_log(sprintf('<<< Exiting Warning($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
}

function Error($txt)
{
	error_log(sprintf('>>> Entering Error($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
	Message($txt, 'Error');
	exit;
	error_log(sprintf('<<< Exiting Error($txt=%s)', is_scalar($txt) ? $txt : gettype($txt)));
}

function LoadMap($enc)
{
	error_log(sprintf('>>> Entering LoadMap($enc=%s)', is_scalar($enc) ? $enc : gettype($enc)));
	$file = dirname(__FILE__).'/'.strtolower($enc).'.map';
	$a = file($file);
	if(empty($a))
		Error('Encoding not found: '.$enc);
	$map = array_fill(0, 256, array('uv'=>-1, 'name'=>'.notdef'));
	foreach($a as $line)
	{
		$e = explode(' ', rtrim($line));
		$c = hexdec(substr($e[0],1));
		$uv = hexdec(substr($e[1],2));
		$name = $e[2];
		$map[$c] = array('uv'=>$uv, 'name'=>$name);
	}
	error_log(sprintf('<<< Exiting LoadMap($enc=%s)', is_scalar($enc) ? $enc : gettype($enc)));
	return $map;
}

function GetInfoFromTrueType($file, $embed, $subset, $map)
{
	error_log(sprintf('>>> Entering GetInfoFromTrueType($file=%s,$embed=%s,$subset=%s,$map=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset), is_scalar($map) ? $map : gettype($map)));
	// Return information from a TrueType font
	try
	{
		$ttf = new TTFParser($file);
		$ttf->Parse();
	}
	catch(Exception $e)
	{
		error_log(sprintf('Exception in GetInfoFromTrueType($file=%s,$embed=%s,$subset=%s,$map=%s): %s', is_scalar($file) ? $file : gettype($file), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset), is_scalar($map) ? $map : gettype($map), $e->getMessage()));
		Error($e->getMessage());
	}
	if($embed)
	{
		if(!$ttf->embeddable)
			Error('Font license does not allow embedding');
		if($subset)
		{
			$chars = array();
			foreach($map as $v)
			{
				if($v['name']!='.notdef')
					$chars[] = $v['uv'];
			}
			$ttf->Subset($chars);
			$info['Data'] = $ttf->Build();
		}
		else
			$info['Data'] = file_get_contents($file);
		$info['OriginalSize'] = strlen($info['Data']);
	}
	$k = 1000/$ttf->unitsPerEm;
	$info['FontName'] = $ttf->postScriptName;
	$info['Bold'] = $ttf->bold;
	$info['ItalicAngle'] = $ttf->italicAngle;
	$info['IsFixedPitch'] = $ttf->isFixedPitch;
	$info['Ascender'] = round($k*$ttf->typoAscender);
	$info['Descender'] = round($k*$ttf->typoDescender);
	$info['UnderlineThickness'] = round($k*$ttf->underlineThickness);
	$info['UnderlinePosition'] = round($k*$ttf->underlinePosition);
	$info['FontBBox'] = array(round($k*$ttf->xMin), round($k*$ttf->yMin), round($k*$ttf->xMax), round($k*$ttf->yMax));
	$info['CapHeight'] = round($k*$ttf->capHeight);
	$info['MissingWidth'] = round($k*$ttf->glyphs[0]['w']);
	$widths = array_fill(0, 256, $info['MissingWidth']);
	foreach($map as $c=>$v)
	{
		if($v['name']!='.notdef')
		{
			if(isset($ttf->chars[$v['uv']]))
			{
				$id = $ttf->chars[$v['uv']];
				$w = $ttf->glyphs[$id]['w'];
				$widths[$c] = round($k*$w);
			}
			else
				Warning('Character '.$v['name'].' is missing');
		}
	}
	$info['Widths'] = $widths;
	error_log(sprintf('<<< Exiting GetInfoFromTrueType($file=%s,$embed=%s,$subset=%s,$map=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset), is_scalar($map) ? $map : gettype($map)));
	return $info;
}

function GetInfoFromType1($file, $embed, $map)
{
	error_log(sprintf('>>> Entering GetInfoFromType1($file=%s,$embed=%s,$map=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($embed) ? $embed : gettype($embed), is_scalar($map) ? $map : gettype($map)));
	// Return information from a Type1 font
	if($embed)
	{
		$f = fopen($file, 'rb');
		if(!$f)
			Error('Can\'t open font file');
		// Read first segment
		$a = unpack('Cmarker/Ctype/Vsize', fread($f,6));
		if($a['marker']!=128)
			Error('Font file is not a valid binary Type1');
		$size1 = $a['size'];
		$data = fread($f, $size1);
		// Read second segment
		$a = unpack('Cmarker/Ctype/Vsize', fread($f,6));
		if($a['marker']!=128)
			Error('Font file is not a valid binary Type1');
		$size2 = $a['size'];
		$data .= fread($f, $size2);
		fclose($f);
		$info['Data'] = $data;
		$info['Size1'] = $size1;
		$info['Size2'] = $size2;
	}

	$afm = substr($file, 0, -3).'afm';
	if(!file_exists($afm))
		Error('AFM font file not found: '.$afm);
	$a = file($afm);
	if(empty($a))
		Error('AFM file empty or not readable');
	foreach($a as $line)
	{
		$e = explode(' ', rtrim($line));
		if(count($e)<2)
			continue;
		$entry = $e[0];
		if($entry=='C')
		{
			$w = $e[4];
			$name = $e[7];
			$cw[$name] = $w;
		}
		elseif($entry=='FontName')
			$info['FontName'] = $e[1];
		elseif($entry=='Weight')
			$info['Weight'] = $e[1];
		elseif($entry=='ItalicAngle')
			$info['ItalicAngle'] = (int)$e[1];
		elseif($entry=='Ascender')
			$info['Ascender'] = (int)$e[1];
		elseif($entry=='Descender')
			$info['Descender'] = (int)$e[1];
		elseif($entry=='UnderlineThickness')
			$info['UnderlineThickness'] = (int)$e[1];
		elseif($entry=='UnderlinePosition')
			$info['UnderlinePosition'] = (int)$e[1];
		elseif($entry=='IsFixedPitch')
			$info['IsFixedPitch'] = ($e[1]=='true');
		elseif($entry=='FontBBox')
			$info['FontBBox'] = array((int)$e[1], (int)$e[2], (int)$e[3], (int)$e[4]);
		elseif($entry=='CapHeight')
			$info['CapHeight'] = (int)$e[1];
		elseif($entry=='StdVW')
			$info['StdVW'] = (int)$e[1];
	}

	if(!isset($info['FontName']))
		Error('FontName missing in AFM file');
	if(!isset($info['Ascender']))
		$info['Ascender'] = $info['FontBBox'][3];
	if(!isset($info['Descender']))
		$info['Descender'] = $info['FontBBox'][1];
	$info['Bold'] = isset($info['Weight']) && preg_match('/bold|black/i', $info['Weight']);
	if(isset($cw['.notdef']))
		$info['MissingWidth'] = $cw['.notdef'];
	else
		$info['MissingWidth'] = 0;
	$widths = array_fill(0, 256, $info['MissingWidth']);
	foreach($map as $c=>$v)
	{
		if($v['name']!='.notdef')
		{
			if(isset($cw[$v['name']]))
				$widths[$c] = $cw[$v['name']];
			else
				Warning('Character '.$v['name'].' is missing');
		}
	}
	$info['Widths'] = $widths;
	error_log(sprintf('<<< Exiting GetInfoFromType1($file=%s,$embed=%s,$map=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($embed) ? $embed : gettype($embed), is_scalar($map) ? $map : gettype($map)));
	return $info;
}

function MakeFontDescriptor($info)
{
	error_log(sprintf('>>> Entering MakeFontDescriptor($info=%s)', is_scalar($info) ? $info : gettype($info)));
	// Ascent
	$fd = "array('Ascent'=>".$info['Ascender'];
	// Descent
	$fd .= ",'Descent'=>".$info['Descender'];
	// CapHeight
	if(!empty($info['CapHeight']))
		$fd .= ",'CapHeight'=>".$info['CapHeight'];
	else
		$fd .= ",'CapHeight'=>".$info['Ascender'];
	// Flags
	$flags = 0;
	if($info['IsFixedPitch'])
		$flags += 1<<0;
	$flags += 1<<5;
	if($info['ItalicAngle']!=0)
		$flags += 1<<6;
	$fd .= ",'Flags'=>".$flags;
	// FontBBox
	$fbb = $info['FontBBox'];
	$fd .= ",'FontBBox'=>'[".$fbb[0].' '.$fbb[1].' '.$fbb[2].' '.$fbb[3]."]'";
	// ItalicAngle
	$fd .= ",'ItalicAngle'=>".$info['ItalicAngle'];
	// StemV
	if(isset($info['StdVW']))
		$stemv = $info['StdVW'];
	elseif($info['Bold'])
		$stemv = 120;
	else
		$stemv = 70;
	$fd .= ",'StemV'=>".$stemv;
	// MissingWidth
	$fd .= ",'MissingWidth'=>".$info['MissingWidth'].')';
	error_log(sprintf('<<< Exiting MakeFontDescriptor($info=%s)', is_scalar($info) ? $info : gettype($info)));
	return $fd;
}

error_log(sprintf('>>> Entering MakeWidthArray($widths=%s)', is_scalar($widths) ? $widths : gettype($widths)));
error_log(sprintf('<<< Exiting MakeWidthArray($widths=%s)', is_scalar($widths) ? $widths : gettype($widths)));
function MakeWidthArray($widths)
{
	$s = "array(\n\t";
	for($c=0;$c<=255;$c++)
	{
		if(chr($c)=="'")
			$s .= "'\\''";
		elseif(chr($c)=="\\")
			$s .= "'\\\\'";
		elseif($c>=32 && $c<=126)
			$s .= "'".chr($c)."'";
		else
			$s .= "chr($c)";
		$s .= '=>'.$widths[$c];
		if($c<255)
			$s .= ',';
		if(($c+1)%22==0)
			$s .= "\n\t";
	}
	$s .= ')';
	return $s;
}

function MakeFontEncoding($map)
{
	error_log(sprintf('>>> Entering MakeFontEncoding($map=%s)', is_scalar($map) ? $map : gettype($map)));
	// Build differences from reference encoding
	$ref = LoadMap('cp1252');
	$s = '';
	$last = 0;
	for($c=32;$c<=255;$c++)
	{
		if($map[$c]['name']!=$ref[$c]['name'])
		{
			if($c!=$last+1)
				$s .= $c.' ';
			$last = $c;
			$s .= '/'.$map[$c]['name'].' ';
		}
	}
	error_log(sprintf('<<< Exiting MakeFontEncoding($map=%s)', is_scalar($map) ? $map : gettype($map)));
	return rtrim($s);
}

function MakeUnicodeArray($map)
{
	error_log(sprintf('>>> Entering MakeUnicodeArray($map=%s)', is_scalar($map) ? $map : gettype($map)));
	// Build mapping to Unicode values
	$ranges = array();
	foreach($map as $c=>$v)
	{
		$uv = $v['uv'];
		if($uv!=-1)
		{
			if(isset($range))
			{
				if($c==$range[1]+1 && $uv==$range[3]+1)
				{
					$range[1]++;
					$range[3]++;
				}
				else
				{
					$ranges[] = $range;
					$range = array($c, $c, $uv, $uv);
				}
			}
			else
				$range = array($c, $c, $uv, $uv);
		}
	}
	$ranges[] = $range;

	foreach($ranges as $range)
	{
		if(isset($s))
			$s .= ',';
		else
			$s = 'array(';
		$s .= $range[0].'=>';
		$nb = $range[1]-$range[0]+1;
		if($nb>1)
			$s .= 'array('.$range[2].','.$nb.')';
		else
			$s .= $range[2];
	}
	$s .= ')';
	error_log(sprintf('<<< Exiting MakeUnicodeArray($map=%s)', is_scalar($map) ? $map : gettype($map)));
	return $s;
}

function SaveToFile($file, $s, $mode)
{
	error_log(sprintf('>>> Entering SaveToFile($file=%s,$s=%s,$mode=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($s) ? $s : gettype($s), is_scalar($mode) ? $mode : gettype($mode)));
	$f = fopen($file, 'w'.$mode);
	if(!$f)
		Error('Can\'t write to file '.$file);
	fwrite($f, $s);
	fclose($f);
	error_log(sprintf('<<< Exiting SaveToFile($file=%s,$s=%s,$mode=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($s) ? $s : gettype($s), is_scalar($mode) ? $mode : gettype($mode)));
}

function MakeDefinitionFile($file, $type, $enc, $embed, $subset, $map, $info)
{
	error_log(sprintf('>>> Entering MakeDefinitionFile($file=%s,$type=%s,$enc=%s,$embed=%s,$subset=%s,$map=%s,$info=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($type) ? $type : gettype($type), is_scalar($enc) ? $enc : gettype($enc), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset), is_scalar($map) ? $map : gettype($map), is_scalar($info) ? $info : gettype($info)));
	$s = "<?php\n";
	$s .= '$type = \''.$type."';\n";
	$s .= '$name = \''.$info['FontName']."';\n";
	$s .= '$desc = '.MakeFontDescriptor($info).";\n";
	$s .= '$up = '.$info['UnderlinePosition'].";\n";
	$s .= '$ut = '.$info['UnderlineThickness'].";\n";
	$s .= '$cw = '.MakeWidthArray($info['Widths']).";\n";
	$s .= '$enc = \''.$enc."';\n";
	$diff = MakeFontEncoding($map);
	if($diff)
		$s .= '$diff = \''.$diff."';\n";
	$s .= '$uv = '.MakeUnicodeArray($map).";\n";
	if($embed)
	{
		$s .= '$file = \''.$info['File']."';\n";
		if($type=='Type1')
		{
			$s .= '$size1 = '.$info['Size1'].";\n";
			$s .= '$size2 = '.$info['Size2'].";\n";
		}
		else
		{
			$s .= '$originalsize = '.$info['OriginalSize'].";\n";
			if($subset)
				$s .= "\$subsetted = true;\n";
		}
	}
	$s .= "?>\n";
	SaveToFile($file, $s, 't');
	error_log(sprintf('<<< Exiting MakeDefinitionFile($file=%s,$type=%s,$enc=%s,$embed=%s,$subset=%s,$map=%s,$info=%s)', is_scalar($file) ? $file : gettype($file), is_scalar($type) ? $type : gettype($type), is_scalar($enc) ? $enc : gettype($enc), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset), is_scalar($map) ? $map : gettype($map), is_scalar($info) ? $info : gettype($info)));
}

function MakeFont($fontfile, $enc='cp1252', $embed=true, $subset=true)
{
	error_log(sprintf('>>> Entering MakeFont($fontfile=%s,$enc=%s,$embed=%s,$subset=%s)', is_scalar($fontfile) ? $fontfile : gettype($fontfile), is_scalar($enc) ? $enc : gettype($enc), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset)));
	// Generate a font definition file
	if(!file_exists($fontfile))
		Error('Font file not found: '.$fontfile);
	$ext = strtolower(substr($fontfile,-3));
	if($ext=='ttf' || $ext=='otf')
		$type = 'TrueType';
	elseif($ext=='pfb')
		$type = 'Type1';
	else
		Error('Unrecognized font file extension: '.$ext);

	$map = LoadMap($enc);

	if($type=='TrueType')
		$info = GetInfoFromTrueType($fontfile, $embed, $subset, $map);
	else
		$info = GetInfoFromType1($fontfile, $embed, $map);

	$basename = substr(basename($fontfile), 0, -4);
	if($embed)
	{
		if(function_exists('gzcompress'))
		{
			$file = $basename.'.z';
			SaveToFile($file, gzcompress($info['Data']), 'b');
			$info['File'] = $file;
			Message('Font file compressed: '.$file);
		}
		else
		{
			$info['File'] = basename($fontfile);
			$subset = false;
			Notice('Font file could not be compressed (zlib extension not available)');
		}
	}

	MakeDefinitionFile($basename.'.php', $type, $enc, $embed, $subset, $map, $info);
	Message('Font definition file generated: '.$basename.'.php');
	error_log(sprintf('<<< Exiting MakeFont($fontfile=%s,$enc=%s,$embed=%s,$subset=%s)', is_scalar($fontfile) ? $fontfile : gettype($fontfile), is_scalar($enc) ? $enc : gettype($enc), is_scalar($embed) ? $embed : gettype($embed), is_scalar($subset) ? $subset : gettype($subset)));
}

if(PHP_SAPI=='cli')
{
	// Command-line interface
	ini_set('log_errors', '0');
	if($argc==1)
		die("Usage: php makefont.php fontfile [encoding] [embed] [subset]\n");
	$fontfile = $argv[1];
	if($argc>=3)
		$enc = $argv[2];
	else
		$enc = 'cp1252';
	if($argc>=4)
		$embed = ($argv[3]=='true' || $argv[3]=='1');
	else
		$embed = true;
	if($argc>=5)
		$subset = ($argv[4]=='true' || $argv[4]=='1');
	else
		$subset = true;
	MakeFont($fontfile, $enc, $embed, $subset);
}
?>
