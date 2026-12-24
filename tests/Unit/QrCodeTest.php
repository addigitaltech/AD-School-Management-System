<?php

namespace Tests\Unit;

use App\Support\QrCode;
use App\Support\QrPng;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pins the PHP encoder to the reference encoder. The expected values below were produced by the reference and the
 * reference output was decoded back by a QR reader for 500 random texts, so a mismatch here means the port is wrong.
 */
class QrCodeTest extends TestCase
{
    public static function vectors(): array
    {
        return [
            ['A', 1, 3, '401410ec11ec11ec11ec11ec11ec11ec6b70f418a37a115f34fc', 'bc9009ae87ca68f1d256b69eb26362086d73d9f0b95f1e9f3dccae752626c3b6'],
            ['https://example.com/v/abc123', 3, 3, '41c68747470733a2f2f6578616d706c652e636f6d2f762f6162633132330ec11ec11ec11ec11ec11ec11ec119a5df6be3f8ec4bd588c7eaf2499b55752c8077fe71e0cebfc64', 'bb9a47454c3e895eb96b020f5a0b266b7f42d988530311978100ba03275a74dd'],
            ['https://ad-staging-web.onrender.com/verify/student/184/3f9a1c07b2d54e68a90b', 5, 4, '4492b6f787374747475607463356a2e7f242f6f316134283d74237f34636166376969613e6167233d703767656232226e643f653e74626535663e686461357932206e62036ecf611d2ecf71166ec571126ec961167ecdaed4725e4eef1230d5a911940da80a2d9e4f8d48a68753c7ae2cdc89b9b26d02a89820a4bf612360b4ebc0e1649457a', '28b93352f684c857919d2eadb9910d9b934210cbba262dfa87de12fe5c0c9a6f'],
            ['https://school.example.org/verify/staff/27/8d1e5c3b9a7f20461e8c5d3b9a7f2046', 5, 2, '4472b6f387864743471607533356a233f236f723369636138676f663f623c203e643576386161653d7860633c6565243e636f72326967213f7766663572326039643676092ecf71137ec461116ec661162ecf31123ecdd90f8612de67b70a704a34acca047eeb7548d4318958f57a6c1cbaaa54100382515939ed22469cacdcf01a80d9e1152', 'c6f89390b155d79c919267ac4fc731c804b43442f83c605b4a920f52a4091e20'],
            ['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 7, 2, '46878787b78787878787878787878787878787878787878787878787878787878787878787878787878787878787878787878787878787878787878787878780878787ec87878711878787ec87878711878787ec87878711878787ec87878711878787ec87878711878787ec87878711878787ec87878711878787ec42434321f1c1c1160bdadaeb5d5858e6450707769071719a8c8888c716262650cecdcdd0862121a701333321dbcacaf2279a9acad1404014228585e7fc0505e7e0e9e99586f9f9b8', 'f461d081f0015b88a3390a99d1ccdb1048f1451cdd5d5f11ef0b9a67f63883bb'],
            ['ahovcjqxelszgnubipwdkryfmtahovcjqxelszgnubipwdkryfmtahovcjqxelszgnubipwdkryfmtahovcjqxelszgnubipwdkryfmtahovcjqxelszgnubipwdkryfmtahovcjqxelszgnubipwdkr', 8, 2, '493796c786a666371676d7a686e74676f75616e7662686563697f726a7076697177636078646a77656b71746c72786b737965627a666c79676d73766e746a6d7561676462686e71697f75686076626f77636976646a70736b71776a7278646179656b78666c72756d73796c746a666371676d7a686e74676f75616e7662686563697f726a7076697177636078646a77656b71746c72786b7562036c777486c1d236f2c9ccfb0dc78ea773e43139c4f5ed37e4cbb95b8d17671680f0601536dccce4dad807818b95130b16cb17bea221fccb91a267035effa2199d9718146bdd748079250779ed7bd4b0a84523512c06f736c', '88b81d7b98d95f1d884fd48f7b1c26f43804f86825c10e57179bc4809d968bdb'],
            ['0;FQ1<GR2=HS3>IT4?JU5@KV6ALW7BMX8CNY9DOZ:EP0;FQ1<GR2=HS3>IT4?JU5@KV6ALW7BMX8CNY9DOZ:EP0;FQ1<GR2=HS3>IT4?JU5@KV6ALW7BMX8CNY9DOZ:EP0;FQ1<GR2=HS3>IT4?JU5@KV6ALW7BMX8CNY9DOZ:EP0;FQ1<GR2=HS3>IT4?JU5@KV6ALW7BMX8CNY9DOZ:', 10, 0, '40a4a4a4a40d5555555553030303030303030303b4b4b4b4b4656565656513131313131313131313c4c4c4c4c4757575757523232323232323232323d4d4d4d4d4858585858533333333333333333333e4e4e4e4e4959595959543434343434343434343f4f4f4f4f4a5a5a5a5a5535353535354545454540404040404b5b5b5b5b5636363636364646464641414141414c5c5c5c5c5737373737374747474742424242424d5d5d5d5d5838383838384848484843434343434e5e5e5e5e5939393939394949494944444444444f5f5f5f5f5a3a3a3a3a3a061939393af39d8d8d833c35f5f5f2c14343434e17e2d2d2dc877f5f5f5bbfbafafaf075f7a7a7a42036868689ca5bababae2f25e5e5e1d8dd6d6d656aec4c4c4364daaaaaaebc2404040cb730b0b0bd29f48484807767b7b7b2238efefefc47be5e5e509729999997453828282e9154646468a1c434343297c0f0f0f310ecfcfcf64', '9a1e105ebef17aa1158e746127b33ff2b15502d15b33ed9d9878f10247c996e0'],
            ['Chukwuemeka Ōkoro — JSS1', 3, 4, '41b4368756b7775656d656b6120c58c6b6f726f20e28094204a5353310ec11ec11ec11ec11ec11ec11ec11ecc4f13947617f9636172f2c0a67834bca0588169c53aeb56f65f1', '67349e0fa6bba8cd209a042a6b2c899ce1c681fd0182c41e711408cac97ca9cf'],
        ];
    }

    #[Test]
    #[DataProvider('vectors')]
    public function it_matches_the_reference_encoder(string $text, int $version, int $mask, string $codewords, string $hash): void
    {
        $qr = QrCode::encode($text);

        $this->assertSame($version, $qr['version'], 'version');
        $this->assertSame($codewords, $qr['codewords'], 'codewords (data + error correction)');
        $this->assertSame($mask, $qr['mask'], 'chosen mask');
        $this->assertSame($hash, hash('sha256', QrCode::matrixText($qr['matrix'])), 'module matrix');
    }

    #[Test]
    public function the_matrix_is_square_with_the_right_size(): void
    {
        $qr = QrCode::encode('https://example.com/v/abc123');

        $this->assertSame(17 + 4 * $qr['version'], count($qr['matrix']));
        $this->assertSame(count($qr['matrix']), count($qr['matrix'][0]));
    }

    #[Test]
    public function text_over_the_limit_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCode::encode(str_repeat('a', QrCode::MAX_BYTES + 1));
    }

    #[Test]
    public function it_renders_a_png_data_uri(): void
    {
        $uri = QrPng::dataUri('https://example.com/v/abc123');

        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $png = base64_decode(substr($uri, strlen('data:image/png;base64,')), true);
        $this->assertNotFalse($png);
        $this->assertStringStartsWith("\x89PNG", $png);
    }
}
